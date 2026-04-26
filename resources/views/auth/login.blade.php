@extends('layouts.app')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-5">
            <div class="shell-panel p-4 p-lg-5">
                <p class="text-uppercase small text-muted mb-2">Secure Login</p>
                <h1 class="h3 mb-4">Sign in to the offline-ready task panel</h1>

                <form method="POST" action="{{ route('login.store') }}" class="vstack gap-3">
                    @csrf
                    <div>
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus>
                    </div>
                    <div>
                        <label class="form-label" for="password">Password</label>
                        <input class="form-control" id="password" name="password" type="password" required>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" id="remember" name="remember" type="checkbox" value="1">
                        <label class="form-check-label" for="remember">Keep me signed in</label>
                    </div>
                    <button class="btn btn-primary btn-lg" type="submit">Login</button>
                </form>
            </div>
        </div>
    </div>
@endsection
