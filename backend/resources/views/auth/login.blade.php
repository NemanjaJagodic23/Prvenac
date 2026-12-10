@extends('layouts.app')

@section('title', 'Prijava')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Prijava</h5>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="{{ route('login') }}">
                    @csrf

                    <div class="mb-3">
                        <label for="email" class="form-label">Email adresa</label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}"
                            class="form-control @error('email') is-invalid @enderror"
                            required autofocus autocomplete="email">
                        @error('email')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Lozinka</label>
                        <input type="password" id="password" name="password"
                            class="form-control @error('password') is-invalid @enderror"
                            required autocomplete="current-password">
                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" id="remember" name="remember" class="form-check-input"
                            {{ old('remember') ? 'checked' : '' }}>
                        <label for="remember" class="form-check-label">Zapamti me</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Prijavi se</button>
                </form>
            </div>
            <div class="card-footer text-center text-muted py-3">
                Nemate nalog? <a href="{{ route('register') }}">Registrujte se</a>
            </div>
        </div>
    </div>
</div>
@endsection
