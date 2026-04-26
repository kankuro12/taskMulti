@extends('layouts.app')

@section('content')
    <div class="shell-panel p-5 text-center">
        <p class="text-uppercase small text-muted mb-2">Offline</p>
        <h1 class="h3 mb-3">Cached dashboard is unavailable right now</h1>
        <p class="text-muted mb-0">Reconnect once to refresh the task panel shell, then the dashboard will reopen from local storage when the network drops.</p>
    </div>
@endsection
