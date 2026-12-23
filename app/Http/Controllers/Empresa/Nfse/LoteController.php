<?php

namespace App\Http\Controllers\Empresa\Nfse;

use App\Http\Controllers\Controller;
use App\Jobs\TransmitirNfse;
use App\Models\Empresa;
use App\Models\Nfse;
use App\Models\NfseContrato;
use App\Services\Nfse\EmissorNfse;
use App\Services\Nfse\SalvarNfse;
use App\Services\Nfse\ValidadorNfse;
use App\Support\NumeroBr;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Emissão mensal em lote: uma NFS-e para cada cliente mensal marcado, na competência escolhida.
 * Também faz o reajuste anual dos valores (ex.: em abril, +5% para todos).
 */
class LoteController extends Controller
{
    public function index(Request $request): View
    {
        $empresa = $this->empresa($request);
        $competencia = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('competencia')) ? $request->query('competencia') : now()->format('Y-m');

        $contratos = $empresa->nfseContratos()->where('ativo', true)->with(['tomador', 'servico'])->get()
            ->sortBy(fn ($c) => mb_strtolower((string) $c->tomador?->razao_social))->values();

        // Notas que já existem para estes clientes nesta competência (pelo lote, avulsas ou de outro cadastro do mesmo cliente)
        $notasDoMes = self::notasDoMes($empresa, $competencia);
        $existentes = $contratos->mapWithKeys(fn ($c) => [$c->id => self::notaExistente($c, $notasDoMes)])->filter();

        return view('empresa.nfse.lote', [
            'empresa' => $empresa,
            'competencia' => $competencia,
            'contratos' => $contratos,
            'existentes' => $existentes,
            'pendencias' => $empresa->pendenciasNfse(),
            'saldo' => $empresa->saldoCreditos(),
        ]);
    }

    public function emitir(Request $request, SalvarNfse $salvar, ValidadorNfse $validador, EmissorNfse $emissor): RedirectResponse
    {
        $empresa = $this->empresa($request);
        $dados = $request->validate([
            'competencia' => ['required', 'date_format:Y-m'],
            'itens' => ['required', 'array'],
            'itens.*.marcado' => ['nullable'],
            'itens.*.valor' => ['nullable', 'string', 'max:20'],
        ]);

        $marcados = collect($dados['itens'])->filter(fn ($i) => ! empty($i['marcado']));
        if ($marcados->isEmpty()) {
            return back()->with('erro', 'Marque pelo menos um cliente.');
        }

        // Um lote por vez em cada empresa: um segundo envio (clique duplo, voltar e reenviar, tela de erro)
        // espera o primeiro terminar e então enxerga as notas que ele criou, em vez de emitir de novo
        $trava = Cache::lock("nfse-lote-empresa-{$empresa->id}", 900);
        try {
            $trava->block((int) config('nfeexpress.nfse.espera_lote_segundos', 60));
        } catch (LockTimeoutException) {
            return redirect()->route('empresa.nfse.index')
                ->with('aviso', 'Já existe uma emissão em lote em andamento para esta empresa. Aguarde alguns minutos e confira a lista antes de enviar de novo.');
        }

        try {
            return $this->emitirComTrava($request, $empresa, $marcados, $dados['competencia'], $salvar, $validador, $emissor);
        } finally {
            $trava->release();
        }
    }

    private function emitirComTrava(Request $request, Empresa $empresa, \Illuminate\Support\Collection $marcados, string $competencia,
        SalvarNfse $salvar, ValidadorNfse $validador, EmissorNfse $emissor): RedirectResponse
    {
        $dados = ['competencia' => $competencia];
        set_time_limit(0); // sem fila (QUEUE_CONNECTION=sync) as notas saem nesta mesma requisição
        $lote = (string) Str::uuid();
        $contratos = $empresa->nfseContratos()->with(['servico', 'tomador'])->whereIn('id', $marcados->keys())->get()->keyBy('id');
        $notasDoMes = self::notasDoMes($empresa, $dados['competencia']);
        $enviadas = 0;
        $semCadastro = [];

        foreach ($marcados as $id => $item) {
            /** @var NfseContrato|null $contrato */
            $contrato = $contratos->get($id);
            if (! $contrato || ! $contrato->servico || $contrato->servico->trashed()) {
                continue;
            }
            // Pessoa excluída depois de virar cliente mensal: pula e avisa, sem interromper o resto do lote
            if (! $contrato->tomador || $contrato->tomador->trashed()) {
                $semCadastro[] = $contrato->tomador?->razao_social ?? "cliente mensal nº {$contrato->id}";

                continue;
            }

            if (self::notaExistente($contrato, $notasDoMes)) {
                continue; // nunca emite duas vezes o mesmo cliente no mesmo mês
            }

            // Tentativas anteriores que nem chegaram a ser enviadas saem da lista
            $empresa->nfses()->where('contrato_id', $contrato->id)->whereDate('competencia', $dados['competencia'].'-01')
                ->where('status', Nfse::REJEITADA)->whereNull('numero_dps')->delete();

            $valor = (float) (NumeroBr::paraBanco($item['valor'] ?? null) ?? $contrato->valor);
            $retencoes = collect($contrato->retencoes ?? [])->map(fn ($pct) => round($valor * (float) $pct / 100, 2))->all();

            try {
                $nfse = $salvar->salvar($empresa, $request->user(), [
                'servico_id' => $contrato->servico_id,
                'destinatario_id' => $contrato->destinatario_id,
                'competencia' => $dados['competencia'],
                'discriminacao' => $contrato->discriminacaoFinal(),
                'valor_servico' => $valor,
                'iss_retido' => $contrato->iss_retido,
                'contrato_id' => $contrato->id,
                    'lote' => $lote,
                ] + $retencoes);
            } catch (ModelNotFoundException) {
                $semCadastro[] = $contrato->tomador->razao_social; // nunca derruba o lote no meio

                continue;
            }

            $problemas = $validador->problemas($nfse->load('empresa'));
            if ($problemas) {
                $nfse->update(['status' => Nfse::REJEITADA, 'motivo' => 'Não enviada: '.implode(' ', $problemas)]);

                continue;
            }

            try {
                $nfse = $emissor->preparar($nfse);
            } catch (\RuntimeException $e) {
                $nfse->update(['status' => Nfse::REJEITADA, 'motivo' => 'Não enviada: '.$e->getMessage()]);

                continue;
            }

            TransmitirNfse::dispatch($nfse);
            $notasDoMes->push($nfse); // o mesmo cliente marcado em dois cadastros não sai em dobro
            $enviadas++;
        }

        $aviso = $enviadas ? null : 'Nenhuma nota foi enviada. Veja os motivos abaixo.';
        if ($semCadastro) {
            $aviso = trim(($aviso ?? '').' Não enviada (o cadastro da pessoa foi excluído; corrija ou exclua o cliente mensal): '
                .implode(', ', $semCadastro).'.');
        }

        return redirect()->route('empresa.nfse.index', ['lote' => $lote])
            ->with('sucesso', $enviadas ? "{$enviadas} NFS-e enviada(s) para a SEFIN Nacional." : null)
            ->with('aviso', $aviso);
    }

    /** Reajuste anual: aplica um percentual sobre o valor dos clientes marcados. */
    public function reajustar(Request $request): RedirectResponse
    {
        $request->merge(['percentual' => NumeroBr::paraBanco($request->input('percentual'))]);
        $dados = $request->validate([
            'percentual' => ['required', 'numeric', 'between:-50,100', 'not_in:0'],
            'contratos' => ['required', 'array', 'min:1'],
            'contratos.*' => ['integer'],
        ], [
            'contratos.required' => 'Marque os clientes que terão o reajuste.',
            'percentual.required' => 'Informe o percentual do reajuste.',
        ]);

        $contratos = $this->empresa($request)->nfseContratos()->whereIn('id', $dados['contratos'])->get();
        foreach ($contratos as $contrato) {
            $contrato->update([
                'valor_anterior' => $contrato->valor,
                'valor' => round((float) $contrato->valor * (1 + (float) $dados['percentual'] / 100), 2),
                'reajustado_em' => now()->toDateString(),
            ]);
        }

        $pct = number_format((float) $dados['percentual'], 2, ',', '.');

        return back()->with('sucesso', "Reajuste de {$pct}% aplicado em {$contratos->count()} cliente(s). Se errou, use \"Desfazer último reajuste\".");
    }

    public function desfazerReajuste(Request $request): RedirectResponse
    {
        $contratos = $this->empresa($request)->nfseContratos()->whereNotNull('valor_anterior')
            ->when($request->input('contratos'), fn ($q, $ids) => $q->whereIn('id', (array) $ids))->get();

        foreach ($contratos as $contrato) {
            $contrato->update(['valor' => $contrato->valor_anterior, 'valor_anterior' => null, 'reajustado_em' => null]);
        }

        return back()->with('sucesso', $contratos->count() ? "Valores anteriores restaurados em {$contratos->count()} cliente(s)." : 'Não há reajuste para desfazer.');
    }

    /** NFS-e autorizadas ou em processamento da competência, de qualquer origem. */
    private static function notasDoMes(Empresa $empresa, string $competencia): \Illuminate\Support\Collection
    {
        return $empresa->nfses()->whereDate('competencia', $competencia.'-01')
            ->whereIn('status', [Nfse::AUTORIZADA, Nfse::PROCESSANDO])
            ->get(['id', 'contrato_id', 'destinatario_id', 'tomador_dados', 'status', 'numero_nfse']);
    }

    /** A nota do mês deste cliente: pelo cadastro mensal, pelo cliente ou pelo CPF/CNPJ do tomador. */
    private static function notaExistente(NfseContrato $contrato, \Illuminate\Support\Collection $notas): ?Nfse
    {
        $doc = preg_replace('/\D/', '', (string) $contrato->tomador?->cpf_cnpj);

        return $notas->first(fn (Nfse $n) => (int) $n->contrato_id === (int) $contrato->id
            || ($contrato->destinatario_id && (int) $n->destinatario_id === (int) $contrato->destinatario_id)
            || ($doc !== '' && preg_replace('/\D/', '', (string) ($n->tomador_dados['cpf_cnpj'] ?? '')) === $doc));
    }

    private function empresa(Request $request): Empresa
    {
        return $request->user()->empresa;
    }
}
