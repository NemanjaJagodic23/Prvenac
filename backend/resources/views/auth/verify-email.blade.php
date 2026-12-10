@extends('layouts.app')

@section('title', 'Potvrdite email adresu')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-7">
        <div class="card shadow-sm">
            <div class="card-header bg-warning">
                <h5 class="mb-0">Potvrdite vašu email adresu</h5>
            </div>
            <div class="card-body p-4">
                <p class="mb-3">
                    Hvala što ste se registrovali! Pre nego što nastavite, molimo vas da potvrdite vašu
                    email adresu klikom na link koji smo vam upravo poslali. Proverite i folder za
                    neželjenu poštu ukoliko niste primili email.
                </p>

                @if (session('success'))
                    <div class="alert alert-success">
                        {{ session('success') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">
                        Pošalji link za potvrdu ponovo
                    </button>
                </form>
            </div>
            <div class="card-footer text-muted py-3">
                <form method="POST" action="{{ route('logout') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-link p-0 text-muted">Odjavi se</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
