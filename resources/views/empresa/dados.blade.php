@extends('layouts.app')

@section('titulo', 'Dados da empresa')

@section('conteudo')
    <div class="max-w-3xl">
        <h1 class="text-2xl font-semibold">Dados da empresa</h1>

        {{-- Ambiente de emissão: testes (homologação) ou notas reais (produção) --}}
        @php($producao = $empresa->ambiente === \App\Models\Empresa::AMBIENTE_PRODUCAO)
        <section id="ambiente" class="mt-6 rounded-2xl border {{ $producao ? 'border-marca-100 bg-marca-50' : 'border-amber-200 bg-amber-50' }} p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm text-slate-600">Ambiente de emissão</p>
                    <p class="text-lg font-semibold {{ $producao ? 'text-marca-900' : 'text-amber-900' }}">
                        {{ $producao ? 'Produção: notas com valor fiscal' : 'Homologação: notas de teste, sem valor fiscal' }}
                    </p>
                    <p class="mt-1 text-sm text-slate-600">Vale para NF-e, NFC-e e NFS-e desta empresa.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('empresa.ambiente.update') }}" class="mt-4 space-y-3"
                  onsubmit="return confirm('{{ $producao ? 'Voltar para HOMOLOGAÇÃO (testes)?' : 'Passar para PRODUÇÃO? As próximas notas terão valor fiscal.' }}')">
                @csrf
                @method('PUT')
                <input type="hidden" name="ambiente" value="{{ $producao ? 2 : 1 }}">
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="confirmo" value="1" class="mt-0.5 rounded border-slate-300">
                    <span>
                        @if ($producao)
                            Entendo que as próximas notas serão só de teste (homologação), sem valor fiscal.
                        @else
                            Entendo que, em produção, as notas emitidas valem de verdade, são enviadas à SEFAZ/Prefeitura e usam créditos.
                        @endif
                    </span>
                </label>
                @error('confirmo')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <button class="rounded-lg px-4 py-2 font-medium {{ $producao ? 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-100' : 'bg-marca-600 text-white hover:bg-marca-700' }}">
                    {{ $producao ? 'Voltar para homologação' : 'Passar para produção' }}
                </button>
                @unless ($producao)
                    <p class="text-xs text-slate-500">Depois de passar para produção, confira a numeração: informe a última NF-e, NFC-e e DPS emitidas de verdade (não as de teste).</p>
                @endunless
            </form>
        </section>

        <form method="POST" action="{{ route('empresa.dados.update') }}" class="mt-6 space-y-6">
            @csrf
            @method('PUT')

            @include('empresa.partials.formulario-dados', [
                'empresa' => $empresa, 'ufs' => $ufs, 'modo' => 'edicao',
                'urlCnpj' => route('empresa.cnpj.mostrar', '00000000000000'),
            ])

            <div class="flex justify-end gap-3">
                <a href="{{ route('empresa.painel') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-slate-700 hover:bg-slate-100">Voltar</a>
                <button type="submit" class="rounded-lg bg-marca-600 px-5 py-2.5 font-medium text-white hover:bg-marca-700">Salvar dados</button>
            </div>
        </form>
    </div>
@endsection
