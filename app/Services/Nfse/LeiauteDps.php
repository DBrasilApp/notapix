<?php

namespace App\Services\Nfse;

use App\Models\Empresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Qual leiaute de DPS cada ambiente aceita.
 *
 * Os dois pacotes oficiais têm a mesma versão (1.01), mas a ordem dos campos mudou com a NT 009
 * (finNFSe obrigatório e descrição do serviço no fim do grupo cServ). A produção restrita (homologação)
 * já exige o novo desde 31/10/2026. Na produção a data mudou mais de uma vez (01/12, depois 07/12/2026),
 * então a data é só um palpite: se a SEFIN recusar o esquema por causa desses campos, o emissor reenvia
 * no outro leiaute e guarda o que funcionou (aprender). Os dois podem ser forçados no .env
 * (NFSE_LEIAUTE_PRODUCAO / NFSE_LEIAUTE_HOMOLOGACAO).
 */
final class LeiauteDps
{
    public const NT009 = 'nt009';

    public const ANTERIOR = 'anterior';

    public static function para(int $ambiente, ?CarbonImmutable $agora = null): string
    {
        $chave = $ambiente === Empresa::AMBIENTE_PRODUCAO ? 'leiaute_producao' : 'leiaute_homologacao';
        $config = (string) config("nfeexpress.nfse.{$chave}", 'auto');

        if (in_array($config, [self::NT009, self::ANTERIOR], true)) {
            return $config;
        }

        $aprendido = Cache::get(self::chaveAprendido($ambiente));
        if (in_array($aprendido, [self::NT009, self::ANTERIOR], true)) {
            return $aprendido;
        }

        if ($ambiente !== Empresa::AMBIENTE_PRODUCAO) {
            return self::NT009;
        }

        $virada = CarbonImmutable::parse((string) config('nfeexpress.nfse.virada_nt009_producao', '2026-12-07'), 'America/Sao_Paulo');

        return ($agora ?? CarbonImmutable::now('America/Sao_Paulo'))->greaterThanOrEqualTo($virada) ? self::NT009 : self::ANTERIOR;
    }

    /** Pode trocar de leiaute sozinho? Só no modo automático (nada forçado no .env). */
    public static function automatico(int $ambiente): bool
    {
        $chave = $ambiente === Empresa::AMBIENTE_PRODUCAO ? 'leiaute_producao' : 'leiaute_homologacao';

        return ! in_array((string) config("nfeexpress.nfse.{$chave}", 'auto'), [self::NT009, self::ANTERIOR], true);
    }

    public static function outro(string $leiaute): string
    {
        return $leiaute === self::NT009 ? self::ANTERIOR : self::NT009;
    }

    /** Guarda o leiaute que a SEFIN aceitou, por algumas horas (a SEFIN pode virar a qualquer momento). */
    public static function aprender(int $ambiente, string $leiaute): void
    {
        Cache::put(self::chaveAprendido($ambiente), $leiaute, now()->addHours(6));
    }

    /** Recusa de esquema causada pela diferença entre os leiautes (campos da NT 009). */
    public static function recusaDeLeiaute(?string $codigo, string $mensagem): bool
    {
        return $codigo === 'E1235' && (bool) preg_match('/finNFSe|xDescServ|cMotivoEmisTI|chNFSeRej/', $mensagem);
    }

    private static function chaveAprendido(int $ambiente): string
    {
        return "nfse.leiaute_aprendido.{$ambiente}";
    }
}
