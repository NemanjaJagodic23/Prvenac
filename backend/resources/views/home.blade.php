@extends('layouts.app')

@section('title', 'Početna strana')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h4 class="mb-1">Dobrodošli, {{ auth()->user()->name }}!</h4>
                <p class="text-muted mb-0">Uspešno ste se prijavili. Email adresa je potvrđena.</p>
            </div>
        </div>
    </div>
</div>
@endsection
