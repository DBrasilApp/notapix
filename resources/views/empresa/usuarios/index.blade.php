@extends('layouts.app')

@section('titulo', 'Usuários')

@section('conteudo')
    <div class="max-w-3xl">
        <h1 class="text-2xl font-semibold">Usuários</h1>
        <p class="mt-1 text-sm text-slate-600">
            Quem entra no NotaPix por {{ $empresa->razao_social }}. Cada pessoa tem o próprio e-mail e senha,
            e todos têm o mesmo acesso: emitir e cancelar notas, cadastros, dados da empresa, certificado e usuários.
        </p>

        <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <ul class="divide-y divide-slate-100">
                @foreach ($usuarios as $u)
                    <li class="p-5 {{ $u->ativo ? '' : 'bg-slate-50' }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium {{ $u->ativo ? 'text-slate-900' : 'text-slate-500' }}">
                                    {{ $u->name }}
                                    @if ($u->is(auth()->user()))<span class="ml-1 text-xs font-normal text-slate-500">(você)</span>@endif
                                </p>
                                <p class="break-all text-sm text-slate-600">{{ $u->email }}</p>
                                <p class="mt-1 text-xs text-slate-500">
                                    @if (! $u->ativo)
                                        <span class="rounded-full bg-slate-200 px-2 py-0.5 text-slate-700">Desativado</span>
                                    @endif
                                    Último acesso: {{ $u->ultimo_acesso_em ? $u->ultimo_acesso_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i') : 'nunca entrou' }}
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" onclick="document.getElementById('senha-{{ $u->id }}').hidden = !document.getElementById('senha-{{ $u->id }}').hidden"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">Trocar senha</button>
                                @unless ($u->is(auth()->user()))
                                    <form method="POST" action="{{ route('empresa.usuarios.ativo', $u->id) }}"
                                          onsubmit="return confirm('{{ $u->ativo ? 'Desativar '.e($u->name).'? Ele não conseguirá mais entrar.' : 'Reativar '.e($u->name).'?' }}')">
                                        @csrf @method('PUT')
                                        <button class="rounded-lg border px-3 py-1.5 text-sm {{ $u->ativo ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-marca-200 text-marca-700 hover:bg-marca-50' }}">
                                            {{ $u->ativo ? 'Desativar' : 'Reativar' }}
                                        </button>
                                    </form>
                                @endunless
                            </div>
                        </div>

                        @php($bag = $errors->getBag('senha'.$u->id))
                        <form id="senha-{{ $u->id }}" method="POST" action="{{ route('empresa.usuarios.senha', $u->id) }}"
                              class="mt-4 grid gap-3 sm:grid-cols-3 sm:items-end" @if ($bag->isEmpty()) hidden @endif>
                            @csrf @method('PUT')
                            <div>
                                <label for="password-{{ $u->id }}" class="block text-sm font-medium text-slate-700">Nova senha</label>
                                <input id="password-{{ $u->id }}" name="password" type="password" autocomplete="new-password" required
                                       class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-marca-500 focus:outline-none">
                            </div>
                            <div>
                                <label for="password_confirmation-{{ $u->id }}" class="block text-sm font-medium text-slate-700">Repita a senha</label>
                                <input id="password_confirmation-{{ $u->id }}" name="password_confirmation" type="password" autocomplete="new-password" required
                                       class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-marca-500 focus:outline-none">
                            </div>
                            <button class="rounded-lg bg-marca-600 px-4 py-2 font-medium text-white hover:bg-marca-700">Salvar senha</button>
                            @foreach ($bag->all() as $erro)
                                <p class="text-sm text-red-600 sm:col-span-3">{{ $erro }}</p>
                            @endforeach
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>

        <form method="POST" action="{{ route('empresa.usuarios.store') }}" class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            @csrf
            <h2 class="text-lg font-semibold">Novo usuário</h2>
            <p class="mt-1 text-sm text-slate-600">O e-mail é o login. Depois de criar, passe o e-mail e a senha para a pessoa; ela pode trocar a senha em "Esqueci a senha".</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><x-campo label="Nome" name="name" required maxlength="150" autocomplete="off" /></div>
                <div class="sm:col-span-2"><x-campo label="E-mail (login)" name="email" type="email" required maxlength="150" autocomplete="off" /></div>
                <x-campo label="Senha" name="password" type="password" required autocomplete="new-password" />
                <x-campo label="Repita a senha" name="password_confirmation" type="password" required autocomplete="new-password" />
            </div>
            <button class="mt-4 rounded-lg bg-marca-600 px-4 py-2.5 font-medium text-white hover:bg-marca-700">Criar usuário</button>
        </form>
    </div>
@endsection
