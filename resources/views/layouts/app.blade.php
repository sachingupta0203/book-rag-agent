<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (!empty($autoRefresh))
        {{-- The page reloads itself while a background job runs. --}}
        <meta http-equiv="refresh" content="{{ $autoRefresh }}">
    @endif
    <title>@yield('title', 'Book Q&A agent')</title>
    <style>
        :root { --ink: #1f2328; --quiet: #59636e; --line: #d8dbe0; --soft: #f6f8fa; --accent: #0969da; --good: #1a7f37; --warn: #9a6700; --bad: #cf222e; }
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, sans-serif; color: var(--ink); margin: 0; font-size: 15px; line-height: 1.5; }
        header { border-bottom: 1px solid var(--line); background: #fff; }
        header .wrap { display: flex; gap: 20px; align-items: center; padding-top: 12px; padding-bottom: 12px; flex-wrap: wrap; }
        header strong { margin-right: 12px; }
        header a { color: var(--quiet); text-decoration: none; }
        header a.on { color: var(--ink); font-weight: 600; }
        .wrap { max-width: 980px; margin: 0 auto; padding: 0 20px; }
        main { padding-top: 24px; padding-bottom: 48px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        h2 { font-size: 17px; margin: 28px 0 8px; }
        p.lead { color: var(--quiet); margin-top: 0; }
        a { color: var(--accent); }
        .card { border: 1px solid var(--line); border-radius: 8px; padding: 16px; margin-bottom: 16px; background: #fff; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
        .stat { border: 1px solid var(--line); border-radius: 8px; padding: 12px; }
        .stat b { display: block; font-size: 20px; }
        .stat span { color: var(--quiet); font-size: 13px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
        th { color: var(--quiet); font-weight: 600; font-size: 13px; }
        form.stack { display: grid; gap: 12px; }
        label { font-weight: 600; font-size: 14px; display: block; margin-bottom: 4px; }
        .hint { color: var(--quiet); font-size: 13px; font-weight: 400; }
        input[type=text], input[type=number], input[type=file], select, textarea { font: inherit; width: 100%; padding: 8px; border: 1px solid #c9ccd1; border-radius: 6px; background: #fff; }
        textarea { min-height: 90px; }
        textarea.code { font-family: ui-monospace, monospace; font-size: 13px; min-height: 280px; }
        .row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .row > * { flex: 0 0 auto; }
        button, .button { font: inherit; padding: 8px 14px; border: 1px solid var(--ink); border-radius: 6px; background: var(--ink); color: #fff; cursor: pointer; text-decoration: none; display: inline-block; }
        button.secondary, .button.secondary { background: #fff; color: var(--ink); border-color: #c9ccd1; }
        button.danger { background: #fff; color: var(--bad); border-color: var(--bad); }
        button.small, .button.small { padding: 3px 10px; font-size: 13px; }
        button:disabled { opacity: .5; cursor: default; }
        .badge { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 12px; font-weight: 600; border: 1px solid currentColor; }
        .badge.ready, .badge.done, .badge.pass { color: var(--good); }
        .badge.queued, .badge.processing, .badge.running { color: var(--warn); }
        .badge.failed, .badge.fail { color: var(--bad); }
        .badge.pinned { color: var(--accent); }
        .flash { padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; }
        .flash.ok { background: #dafbe1; }
        .flash.error { background: #ffebe9; }
        .flash.warn { background: #fff8c5; }
        .bar { height: 8px; background: var(--soft); border-radius: 4px; overflow: hidden; }
        .bar i { display: block; height: 100%; background: var(--accent); }
        pre { background: var(--soft); padding: 10px; border-radius: 6px; overflow-x: auto; font-size: 13px; white-space: pre-wrap; }
        details summary { cursor: pointer; color: var(--quiet); font-size: 13px; }
        .muted { color: var(--quiet); }
        .inference { color: var(--warn); }
        .subnav { display: flex; gap: 16px; border-bottom: 1px solid var(--line); margin: 16px 0; flex-wrap: wrap; }
        .subnav a { padding: 6px 0; text-decoration: none; color: var(--quiet); }
        .subnav a.on { color: var(--ink); border-bottom: 2px solid var(--ink); font-weight: 600; }
        .pagination { display: flex; gap: 6px; list-style: none; padding: 0; flex-wrap: wrap; }
        .pagination li > * { padding: 2px 10px; border: 1px solid var(--line); border-radius: 6px; display: inline-block; }
        .pagination .active > * { background: var(--ink); color: #fff; }
        .empty { text-align: center; padding: 32px; color: var(--quiet); }
    </style>
</head>
<body>
<header>
    <div class="wrap">
        <strong>Book Q&amp;A agent</strong>
        <a href="{{ route('ask') }}" @class(['on' => request()->routeIs('ask')])>Ask</a>
        <a href="{{ route('books.index') }}" @class(['on' => request()->routeIs('books.*', 'evals.*', 'chunks.*')])>Books</a>
        <a href="{{ route('costs') }}" @class(['on' => request()->routeIs('costs')])>Costs</a>
        <a href="{{ route('settings') }}" @class(['on' => request()->routeIs('settings')])>Settings</a>
    </div>
</header>
<main class="wrap">
    @if (session('ok'))
        <div class="flash ok">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="flash error">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="flash error">
            @foreach ($errors->all() as $message)
                <div>{{ $message }}</div>
            @endforeach
        </div>
    @endif

    @yield('content')
</main>
@stack('scripts')
</body>
</html>
