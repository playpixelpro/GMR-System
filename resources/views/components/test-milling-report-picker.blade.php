@props(['type', 'piles'])

<button type="button" class="btn btn-outline btn-primary btn-sm" data-tm-open="tm-report-picker-{{ $type }}" @disabled($piles->isEmpty())>
    <span class="icon-[tabler--file-description] size-4"></span>
    TM Report
</button>

<div id="tm-report-picker-{{ $type }}" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4 backdrop-blur-xs" role="dialog" aria-modal="true" aria-labelledby="tm-report-picker-title-{{ $type }}" data-tm-modal>
    <div class="relative w-full max-w-xl rounded-2xl border border-base-content/10 bg-base-100 p-6 text-base-content shadow-2xl">
        <button type="button" class="btn btn-sm btn-circle btn-ghost absolute right-2 top-2" aria-label="Close" data-tm-close>✕</button>
        <h2 id="tm-report-picker-title-{{ $type }}" class="text-lg font-semibold">Test Milling Report</h2>
        <p class="mt-1 text-sm text-base-content/70">Choose a pile from this {{ strtoupper($type) }} report to open its Annex 7 details.</p>
        <form method="GET" class="mt-5 space-y-4" data-tm-report-picker data-url-template="{{ route('test-milling-reports.show', [$type, '__PILE__']) }}">
            <label class="form-control">
                <span class="label-text mb-2 font-medium">Pile</span>
                <select name="pile_id" class="select select-bordered w-full" required>
                    <option value="">Select a pile</option>
                    @foreach($piles as $pile)
                        <option value="{{ $pile->id }}">{{ $pile->warehouse?->name ?? 'No warehouse' }} · Pile {{ $pile->pile_number ?? $pile->number ?? $pile->id }} · {{ $pile->variety ?? 'Variety not set' }}</option>
                    @endforeach
                </select>
            </label>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="btn btn-ghost" data-tm-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Continue</button>
            </div>
        </form>
    </div>
</div>

@once
    <script>
        document.addEventListener('click', function (event) {
            const openButton = event.target.closest('[data-tm-open]');
            if (openButton) {
                const modal = document.getElementById(openButton.dataset.tmOpen);
                modal?.classList.remove('hidden');
                modal?.classList.add('flex');
                modal?.querySelector('select')?.focus();
                return;
            }

            const closeButton = event.target.closest('[data-tm-close]');
            if (closeButton) {
                const modal = closeButton.closest('[data-tm-modal]');
                modal?.classList.add('hidden');
                modal?.classList.remove('flex');
                return;
            }

            if (event.target.matches('[data-tm-modal]')) {
                event.target.classList.add('hidden');
                event.target.classList.remove('flex');
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            document.querySelectorAll('[data-tm-modal].flex').forEach(function (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            });
        });

        document.addEventListener('submit', function (event) {
            const form = event.target.closest('[data-tm-report-picker]');
            if (!form) return;

            const pileId = form.querySelector('[name="pile_id"]').value;
            form.action = form.dataset.urlTemplate.replace('__PILE__', encodeURIComponent(pileId));
        });
    </script>
@endonce
