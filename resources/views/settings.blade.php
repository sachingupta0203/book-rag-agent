@extends('layouts.app')
@section('title', 'Settings')

@section('content')
<h1>Settings</h1>
<p class="lead">What the app is running with right now. Change values in <code>.env</code>, then reload (run <code>php artisan config:clear</code> if you cached config).</p>

@foreach ($warnings as $warning)
    <div class="flash warn">{{ $warning }}</div>
@endforeach

<div class="grid">
    <div class="card">
        <h2 style="margin-top:0">Embeddings</h2>
        <table>
            <tr><th>Driver</th><td>{{ $rag['embeddings']['driver'] }}</td></tr>
            <tr><th>Model</th><td>{{ $rag['embeddings']['driver'] === 'ollama' ? $rag['embeddings']['ollama']['model'] : ($rag['embeddings']['driver'] === 'openai' ? $rag['embeddings']['openai']['model'] : 'fake-hash') }}</td></tr>
            <tr><th>Dimensions</th><td>{{ $rag['embeddings']['dimensions'] }} @if ($vectorDims) (table: {{ $vectorDims }}) @endif</td></tr>
            <tr><th>OpenAI key</th><td>{{ filled($rag['embeddings']['openai']['key']) ? 'set' : 'not set' }}</td></tr>
        </table>
    </div>
    <div class="card">
        <h2 style="margin-top:0">Answers</h2>
        <table>
            <tr><th>Driver</th><td>{{ $rag['chat']['driver'] }}</td></tr>
            <tr><th>Model</th><td>{{ $rag['chat']['driver'] === 'ollama' ? $rag['chat']['ollama']['model'] : ($rag['chat']['driver'] === 'anthropic' ? $rag['chat']['anthropic']['model'] : 'fake') }}</td></tr>
            @if ($rag['chat']['driver'] === 'anthropic')
                <tr><th>Beyond mode</th><td>{{ $rag['chat']['anthropic']['beyond_model'] }}</td></tr>
            @endif
            <tr><th>Max output</th><td>{{ $rag['chat']['max_tokens'] }} tokens</td></tr>
            <tr><th>Claude key</th><td>{{ filled($rag['chat']['anthropic']['key']) ? 'set' : 'not set' }}</td></tr>
        </table>
    </div>
    <div class="card">
        <h2 style="margin-top:0">Chunking and retrieval</h2>
        <table>
            <tr><th>Chunk size</th><td>{{ $rag['chunking']['target_tokens'] }} tokens</td></tr>
            <tr><th>Overlap</th><td>{{ $rag['chunking']['overlap_tokens'] }} tokens</td></tr>
            <tr><th>Top k</th><td>{{ $rag['retrieval']['top_k'] }}</td></tr>
            <tr><th>Max distance</th><td>{{ $rag['retrieval']['max_distance'] ?? 'none' }}</td></tr>
        </table>
    </div>
    <div class="card">
        <h2 style="margin-top:0">System</h2>
        <table>
            <tr><th>pgvector</th><td>{{ $pgvector ?? 'not found' }}</td></tr>
            <tr><th>Queue</th><td>{{ $queue }}</td></tr>
            @if ($pendingJobs !== null)<tr><th>Jobs waiting</th><td>{{ $pendingJobs }}</td></tr>@endif
            @if ($failedJobs !== null)<tr><th>Failed jobs</th><td>{{ $failedJobs }}</td></tr>@endif
            <tr><th>Upload limit</th><td>{{ $uploadLimit }}</td></tr>
        </table>
    </div>
</div>
<p class="hint">API keys are never shown here, only whether they are set.</p>
@endsection
