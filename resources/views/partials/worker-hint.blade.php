@if (config('queue.default') !== 'sync')
    <div class="flash warn">
        This runs in a background job. If it stays "queued", start a worker in another terminal:
        <code>php artisan queue:work</code>. The page refreshes by itself.
    </div>
@endif
