<?php

namespace App\Http\Controllers\Empresa;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Empresa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Troca o ambiente de emissão da empresa: homologação (testes, sem valor fiscal) ou produção (notas reais).
 * Vale para NF-e, NFC-e e NFS-e da empresa.
 */
class AmbienteController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        /** @var Empresa $empresa */
        $empresa = $request->user()->empresa;
        $dados = $request->validate([
            'ambiente' => ['required', 'in:1,2'],
            'confirmo' => ['accepted'],
        ], [
            'confirmo.accepted' => 'Marque a confirmação para trocar o ambiente.',
        ]);

        $novo = (int) $dados['ambiente'];
        if ($novo === $empresa->ambiente) {
            return redirect()->route('empresa.dados')->with('sucesso', 'A empresa já está neste ambiente.');
        }

        if ($novo === Empresa::AMBIENTE_PRODUCAO) {
            $faltando = [];
            if (! $empresa->dadosCadastraisCompletos()) {
                $faltando[] = 'completar os dados da empresa';
            }
            if (! $empresa->temCertificadoValido()) {
                $faltando[] = 'enviar o certificado digital A1';
            }
            if ($faltando) {
                return redirect()->route('empresa.dados')
                    ->with('erro', 'Antes de ir para produção é preciso '.implode(' e ', $faltando).'.');
            }
        }

        $anterior = $empresa->ambiente;
        $empresa->update(['ambiente' => $novo]);
        Auditoria::registrar('ambiente_alterado', $empresa, ['de' => $anterior, 'para' => $novo]);

        return redirect()->route('empresa.dados')->with('sucesso', $novo === Empresa::AMBIENTE_PRODUCAO
            ? 'Empresa em PRODUÇÃO: as próximas notas têm valor fiscal. Confira abaixo a numeração (última NF-e, NFC-e e DPS emitidas de verdade).'
            : 'Empresa em homologação: as próximas notas são só de teste, sem valor fiscal.');
    }
}
