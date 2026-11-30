<?php

namespace App\Console\Commands;

use App\Models\Auditoria;
use App\Models\Empresa;
use App\Rules\Cnpj;
use Illuminate\Console\Command;

/** Troca o ambiente de emissão de uma empresa pelo servidor. */
class EmpresaAmbiente extends Command
{
    protected $signature = 'empresa:ambiente {cnpj : CNPJ da empresa} {ambiente : producao ou homologacao}';

    protected $description = 'Passa a empresa para produção (notas reais) ou homologação (testes)';

    public function handle(): int
    {
        $empresa = Empresa::where('cnpj', Cnpj::somenteNumeros($this->argument('cnpj')))->first();
        if (! $empresa) {
            $this->error('Empresa não encontrada.');

            return self::FAILURE;
        }

        $novo = match (mb_strtolower($this->argument('ambiente'))) {
            'producao', 'produção', '1' => Empresa::AMBIENTE_PRODUCAO,
            'homologacao', 'homologação', '2' => Empresa::AMBIENTE_HOMOLOGACAO,
            default => null,
        };
        if (! $novo) {
            $this->error('Use "producao" ou "homologacao".');

            return self::FAILURE;
        }

        $anterior = $empresa->ambiente;
        $empresa->update(['ambiente' => $novo]);
        Auditoria::registrar('ambiente_alterado', $empresa, ['de' => $anterior, 'para' => $novo, 'via' => 'comando']);

        $this->info($empresa->razao_social.': agora em '.($novo === Empresa::AMBIENTE_PRODUCAO ? 'PRODUÇÃO' : 'homologação').'.');

        return self::SUCCESS;
    }
}
