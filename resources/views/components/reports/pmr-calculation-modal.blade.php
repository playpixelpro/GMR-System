@props(['modalId', 'calculation', 'pile', 'firstRecord', 'warehouseName', 'pileNumber', 'variety', 'amrRateValue', 'pmrRateValue', 'reestablishment', 'hasPmrTrials'])

  <div id="{{ $modalId }}"
       class="pmr-modal fixed inset-0 z-50 hidden items-center justify-center p-2.5 sm:p-4 bg-black/60 backdrop-blur-xs transition-opacity duration-200"
       role="dialog"
       tabindex="-1"
       aria-modal="true"
       aria-labelledby="{{ $modalId }}-title">
    <div class="relative w-full max-w-3xl rounded-xl border border-base-content/15 bg-base-100 shadow-2xl overflow-hidden max-h-[90vh] flex flex-col my-auto">

      <!-- Modal Header -->
      <div class="flex items-center justify-between border-b border-base-content/10 px-3 py-2.5 sm:px-4 sm:py-3 bg-base-200/50 shrink-0">
        <div>
          <h3 id="{{ $modalId }}-title" class="text-xs font-semibold text-base-content flex items-center gap-2 sm:text-sm">
            <span class="icon-[tabler--calculator] size-4.5 text-primary"></span>
            PMR Computation Breakdown (3 Trials - NFA Rules)
          </h3>
          <p class="mt-0.5 text-[11px] text-base-content/60 sm:text-xs">
            Warehouse: <span class="font-medium text-base-content">{{ $warehouseName }}</span> •
            Pile: <span class="font-medium text-base-content">{{ $pileNumber }}</span> •
            Variety: <span class="font-medium text-base-content">{{ $variety }}</span>
          </p>
          @if ($pile?->pmr_status)
            <p class="mt-1 text-[11px] text-base-content/60 sm:text-xs">
              Pile status: <span class="font-semibold uppercase text-secondary">{{ $pile->pmr_status }}</span>
            </p>
          @endif
        </div>
        <button type="button"
                class="btn btn-circle btn-text btn-xs text-base-content/70 hover:text-base-content cursor-pointer"
                aria-label="Close modal"
                data-close-modal="{{ $modalId }}">
          <span class="icon-[tabler--x] size-4"></span>
        </button>
      </div>

      <!-- Modal Body (Scrollable) -->
      <div class="flex-1 space-y-3 overflow-y-auto p-3 text-[11px] sm:space-y-3.5 sm:p-4 sm:text-xs">
        {{-- Status Summary Alert --}}
        @if (! $hasPmrTrials)
          <x-alert-box type="neutral" size="sm" icon="icon-[tabler--clock]" title="Pending PMR Trials (0/3)">
            <p class="text-xs mt-0.5 opacity-80">No laboratory milling trials have been entered yet for this pile. Exactly 3 laboratory milling trials are required to establish the PMR.</p>
          </x-alert-box>
        @elseif ($calculation->isHistoricalLegacy())
          <x-alert-box type="neutral" size="sm" icon="icon-[tabler--history]" title="Historical Legacy Record ({{ count($calculation->trials) }} Trials)">
            <p class="text-xs mt-0.5 opacity-80">This PMR was recorded under a legacy requirement. Under current NFA guidelines, PMR requires 3 laboratory milling trials and must be re-established.</p>
          </x-alert-box>
        @elseif ($calculation->isValid)
          <x-alert-box type="primary" size="sm" icon="icon-[tabler--circle-check]" title="Recommended PMR: {{ $calculation->getFormattedPmrRate() }}" :message="$calculation->statusMessage" />
        @elseif ($calculation->isInvalid())
          <x-alert-box type="error" size="sm" icon="icon-[tabler--alert-triangle]" title="Retest Required: {{ $calculation->outlierCount }} Outliers / Rule Failure" :message="$calculation->statusMessage" />
        @else
          <x-alert-box type="neutral" size="sm" icon="icon-[tabler--clock]" title="Calculation Incomplete" :message="$calculation->statusMessage" />
        @endif

        {{-- Statistical Boundary Cards (±2% of Median) --}}
        <div>
          <h4 class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-base-content/60 sm:text-xs">1. Outlier Boundary Parameters (±2% of Median)</h4>
          <div class="grid grid-cols-3 gap-2">
            <div class="bg-base-200/50 p-2 rounded-lg border border-base-content/10 text-center">
              <span class="block text-[10px] text-base-content/60 sm:text-xs">Median Recovery</span>
              <span class="mt-0.5 block font-mono text-xs font-bold text-base-content sm:text-sm">{{ $calculation->getFormattedMedian() }}</span>
              <span class="block text-[10px] text-base-content/50 sm:text-xs">Middle trial rate</span>
            </div>
            <div class="bg-base-200/50 p-2 rounded-lg border border-base-content/10 text-center">
              <span class="block text-[10px] text-base-content/60 sm:text-xs">Lower Limit (-2%)</span>
              <span class="mt-0.5 block font-mono text-xs font-bold text-base-content sm:text-sm">{{ $calculation->getFormattedLowerLimit() }}</span>
              <span class="block text-[10px] text-base-content/50 sm:text-xs">Median &times; 0.98</span>
            </div>
            <div class="bg-base-200/50 p-2 rounded-lg border border-base-content/10 text-center">
              <span class="block text-[10px] text-base-content/60 sm:text-xs">Upper Limit (+2%)</span>
              <span class="mt-0.5 block font-mono text-xs font-bold text-base-content sm:text-sm">{{ $calculation->getFormattedUpperLimit() }}</span>
              <span class="block text-[10px] text-base-content/50 sm:text-xs">Median &times; 1.02</span>
            </div>
          </div>
        </div>

        {{-- Trials Analysis Table --}}
        <div>
          <h4 class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-base-content/60 sm:text-xs">2. Laboratory Trial Evaluation &amp; Outlier Status</h4>
          <div class="overflow-x-auto border border-base-content/10 rounded-lg">
            <table class="table table-sm w-full text-xs sm:text-sm">
              <thead class="bg-base-200/60 text-[10px] font-semibold uppercase text-base-content sm:text-xs">
                <tr>
                  <th class="py-1 px-2">Trial</th>
                  <th class="text-end py-1 px-2">Palay Input (kg)</th>
                  <th class="text-end py-1 px-2">Rice Rec (kg)</th>
                  <th class="text-end py-1 px-2">Recovery %</th>
                  <th class="text-center py-1 px-2">Status</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($calculation->trials as $trialRow)
                  <tr class="border-b border-base-content/10">
                    <td class="px-1.5 py-1 font-medium sm:px-2">Trial {{ $trialRow['trial_number'] }}</td>
                    <td class="text-end font-mono py-1 px-2">{{ $trialRow['palay_input_kg'] !== null ? number_format($trialRow['palay_input_kg'], 2) : '—' }}</td>
                    <td class="text-end font-mono py-1 px-2">{{ $trialRow['rice_recovery_kg'] !== null ? number_format($trialRow['rice_recovery_kg'], 2) : '—' }}</td>
                    <td class="text-end font-mono font-semibold py-1 px-2 text-primary">{{ number_format($trialRow['milling_recovery'], 2) }}%</td>
                    <td class="text-center py-1 px-2">
                      @if ($trialRow['status'] === 'VALID')
                        <span class="badge badge-soft badge-primary text-xs font-medium inline-flex items-center gap-1 py-0 px-1.5">
                          <span class="icon-[tabler--check] size-3"></span>
                          VALID
                        </span>
                      @elseif ($trialRow['status'] === 'OUTLIER')
                        <span class="badge badge-soft badge-secondary text-xs font-medium inline-flex items-center gap-1 py-0 px-1.5">
                          <span class="icon-[tabler--alert-circle] size-3"></span>
                          OUTLIER (Excluded)
                        </span>
                      @else
                        <span class="badge badge-soft badge-neutral text-xs font-medium py-0 px-1.5">PENDING</span>
                      @endif
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="5" class="py-4 text-center text-base-content/60">No laboratory test milling trials entered yet for this pile.</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <p class="mt-1 text-[10px] text-base-content/60 sm:text-xs">
            * PMR uses 3 laboratory milling trials. Outliers falling outside the ±2% limits are excluded from the PMR calculation, but preserved in the record.
          </p>
        </div>

        {{-- Statistical Quality Check (Coefficient of Variation) --}}
        <div>
          <h4 class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-base-content/60 sm:text-xs">3. Statistical Quality Check (CV Rule: CV ≤ 5.00%)</h4>
          <div class="bg-base-200/40 p-2.5 rounded-lg border border-base-content/10 space-y-2">
            <div class="grid grid-cols-3 gap-2 text-center">
              <div class="bg-base-100 p-2 rounded border border-base-content/10">
                <span class="block text-[10px] text-base-content/60 sm:text-xs">Valid Mean</span>
                <span class="mt-0.5 block font-mono text-xs font-bold text-base-content sm:text-sm">{{ $calculation->getFormattedMean() }}</span>
                <span class="block text-[10px] text-base-content/50 sm:text-xs">Arithmetic mean</span>
              </div>
              <div class="bg-base-100 p-2 rounded border border-base-content/10">
                <span class="block text-[10px] text-base-content/60 sm:text-xs">Std Dev (s)</span>
                <span class="mt-0.5 block font-mono text-xs font-bold text-base-content sm:text-sm">{{ $calculation->getFormattedStandardDeviation() }}</span>
                <span class="block text-[10px] text-base-content/50 sm:text-xs">Sample SD (N-1)</span>
              </div>
              <div class="bg-base-100 p-2 rounded border border-base-content/10">
                <span class="block text-[10px] text-base-content/60 sm:text-xs">Coeff. of Variation</span>
                <span class="mt-0.5 block font-mono text-xs font-bold sm:text-sm {{ $calculation->isCvValid ? 'text-primary' : ($calculation->coefficientOfVariation !== null ? 'text-secondary' : 'text-base-content') }}">
                  {{ $calculation->getFormattedCv() }}
                </span>
                <span class="block text-[10px] text-base-content/50 sm:text-xs">(s / Mean) &times; 100</span>
              </div>
            </div>

            <div class="flex flex-col gap-1 border-t border-base-content/10 pt-1 text-[10px] sm:flex-row sm:items-center sm:justify-between sm:text-xs">
              <span class="text-base-content/70">NFA Requirement: <strong class="text-base-content">CV ≤ 5.00%</strong></span>
              @if ($calculation->isCvValid)
                <span class="badge badge-soft badge-primary text-xs font-semibold py-0.5 px-2">
                  <span class="icon-[tabler--circle-check] size-3.5 mr-1"></span>
                  PASSED (CV ≤ 5.00%)
                </span>
              @elseif ($calculation->coefficientOfVariation !== null)
                <span class="badge badge-soft badge-secondary text-xs font-semibold py-0.5 px-2">
                  <span class="icon-[tabler--alert-circle] size-3.5 mr-1"></span>
                  FAILED (CV &gt; 5.00%)
                </span>
              @else
                <span class="badge badge-soft badge-neutral text-xs py-0.5 px-2">INSUFFICIENT DATA</span>
              @endif
            </div>
          </div>
        </div>

        {{-- Final PMR Calculation Result & Re-establishment Checks --}}
        <div class="bg-base-200/40 p-3 rounded-lg border border-base-content/10 space-y-2.5">
          <h4 class="text-[10px] font-semibold uppercase tracking-wider text-base-content/60 sm:text-xs">4. Final PMR Establishment &amp; Re-establishment Criteria</h4>
          <div class="flex items-start justify-between gap-2 text-[10px] sm:items-center sm:text-xs">
            <div>
              <p class="text-base-content/80">
                <span class="font-medium text-base-content">Valid Trials:</span> {{ $calculation->validTrialCount }} of {{ $calculation->requiredTrials }} required
                @if ($calculation->outlierCount > 0)
                  <span class="text-secondary font-medium">({{ $calculation->outlierCount }} outlier excluded)</span>
                @endif
              </p>
              <p class="text-[10px] text-base-content/60 sm:text-xs">
                PMR = Arithmetic mean of valid laboratory milling results
              </p>
            </div>
            <div class="text-end">
              <span class="block text-[10px] text-base-content/60 sm:text-xs">Computed PMR</span>
              <span class="font-mono text-lg font-bold leading-tight text-primary sm:text-xl">{{ $calculation->getFormattedPmrRate() }}</span>
            </div>
          </div>

          <div class="pt-2 border-t border-base-content/10 space-y-2 text-xs">
            {{-- Check 1: 60.0% Benchmark --}}
            <div class="flex flex-col items-start gap-1 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <span class="text-base-content/80 font-medium">Benchmark Rule (PMR &amp; AMR &gt; 60.0%):</span>
                <p class="text-xs text-base-content/60">Flagged if PMR or AMR is 60.0% or below</p>
              </div>
              @if ($reestablishment['is_pmr_below_60'])
                <span class="badge badge-soft badge-secondary px-2 py-0.5 text-[10px] font-semibold sm:text-xs">
                  <span class="icon-[tabler--alert-circle] size-3.5 mr-1"></span>
                  PMR &le; 60.0% (Failed)
                </span>
              @elseif ($pmrRateValue !== null)
                <span class="badge badge-soft badge-primary px-2 py-0.5 text-[10px] font-semibold sm:text-xs">
                  <span class="icon-[tabler--circle-check] size-3.5 mr-1"></span>
                  OK (&gt; 60.0%)
                </span>
              @else
                <span class="badge badge-soft badge-neutral px-2 py-0.5 text-[10px] sm:text-xs">—</span>
              @endif
            </div>

            {{-- Check 2: PMR vs AMR --}}
            @if ($amrRateValue !== null)
              <div class="flex flex-col items-start gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <span class="text-base-content/80 font-medium">Recovery Relationship (PMR &ge; AMR):</span>
                  <p class="text-[10px] text-base-content/60 sm:text-xs">AMR: {{ number_format($amrRateValue, 2) }}% • PMR: {{ $pmrRateValue !== null ? number_format($pmrRateValue, 2).'%' : '—' }}</p>
                </div>
                @if ($reestablishment['is_pmr_below_amr'])
                  <span class="badge badge-soft badge-secondary px-2 py-0.5 text-[10px] font-semibold sm:text-xs">
                    <span class="icon-[tabler--alert-circle] size-3.5 mr-1"></span>
                    PMR &lt; AMR (Failed)
                  </span>
                @elseif ($pmrRateValue !== null)
                  <span class="badge badge-soft badge-primary px-2 py-0.5 text-[10px] font-semibold sm:text-xs">
                    <span class="icon-[tabler--circle-check] size-3.5 mr-1"></span>
                    OK (PMR &ge; AMR)
                  </span>
                @else
                  <span class="badge badge-soft badge-neutral px-2 py-0.5 text-[10px] sm:text-xs">—</span>
                @endif
              </div>

              {{-- Check 3: AMR Divergence Rule --}}
              <div class="flex flex-col items-start gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <span class="text-base-content/80 font-medium">Spread Rule (AMR within 3.0% of PMR):</span>
                  @php
                    $diff = ($pmrRateValue !== null) ? round($pmrRateValue - $amrRateValue, 4) : null;
                  @endphp
                  <p class="text-[10px] text-base-content/60 sm:text-xs">Spread (PMR - AMR): {{ $diff !== null ? number_format($diff, 2).' pts' : '—' }} (Max 3.0 pts)</p>
                </div>
                @if ($reestablishment['is_amr_divergent_from_pmr'])
                  <span class="badge badge-soft badge-secondary px-2 py-0.5 text-[10px] font-semibold sm:text-xs">
                    <span class="icon-[tabler--alert-circle] size-3.5 mr-1"></span>
                    AMR &lt; PMR by &gt; 3.0% (Failed)
                  </span>
                @elseif ($pmrRateValue !== null)
                  <span class="badge badge-soft badge-primary px-2 py-0.5 text-[10px] font-semibold sm:text-xs">
                    <span class="icon-[tabler--circle-check] size-3.5 mr-1"></span>
                    OK (Spread &le; 3.0 pts)
                  </span>
                @else
                  <span class="badge badge-soft badge-neutral px-2 py-0.5 text-[10px] sm:text-xs">—</span>
                @endif
              </div>
            @endif

            {{-- Summary Re-establishment Determination --}}
            <div class="flex flex-col items-start gap-1 border-t border-base-content/10 pt-2 sm:flex-row sm:items-center sm:justify-between">
              <span class="text-[11px] font-semibold text-base-content sm:text-xs">Re-establishment Status:</span>
              @if (! $hasPmrTrials)
                <span class="badge badge-soft badge-neutral px-2 py-1 text-[10px] font-bold sm:px-2.5 sm:text-xs">
                  <span class="icon-[tabler--clock] size-3.5 mr-1"></span>
                  PENDING PMR TRIALS (0/3)
                </span>
              @elseif ($reestablishment['requires_reestablishment'])
                <span class="badge badge-soft badge-secondary px-2 py-1 text-[10px] font-bold sm:px-2.5 sm:text-xs">
                  <span class="icon-[tabler--refresh] size-3.5 mr-1"></span>
                  RE-ESTABLISHMENT REQUIRED
                </span>
              @elseif ($calculation->isValid)
                <span class="badge badge-soft badge-primary px-2 py-1 text-[10px] font-bold sm:px-2.5 sm:text-xs">
                  <span class="icon-[tabler--check] size-3.5 mr-1"></span>
                  ESTABLISHED / PASSED
                </span>
              @else
                <span class="badge badge-soft badge-neutral px-2 py-1 text-[10px] sm:px-2.5 sm:text-xs">PENDING</span>
              @endif
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="flex shrink-0 justify-end gap-2 border-t border-base-content/10 bg-base-200/30 px-3 py-2 sm:px-4 sm:py-2.5">
        @if (! $hasPmrTrials)
          <a href="{{ route('records.create', ['type' => 'pmr', 'pile_id' => $pile?->id]) }}" class="btn btn-secondary btn-xs sm:btn-sm">
            <span class="icon-[tabler--plus] size-4"></span>
            Add PMR Trials
          </a>
        @endif
        @if ($pile)
          <a href="{{ route('pmr.breakdown.pile.pdf', $pile) }}" class="btn btn-outline btn-primary btn-xs sm:btn-sm" title="Download this PMR computation breakdown as PDF">
            <span class="icon-[tabler--file-type-pdf] size-4"></span>
            Generate PDF
          </a>
        @elseif ($firstRecord)
          <a href="{{ route('pmr.breakdown.record.pdf', $firstRecord) }}" class="btn btn-outline btn-primary btn-xs sm:btn-sm" title="Download this PMR computation breakdown as PDF">
            <span class="icon-[tabler--file-type-pdf] size-4"></span>
            Generate PDF
          </a>
        @endif
        <button type="button" class="btn btn-soft btn-secondary btn-xs cursor-pointer sm:btn-sm" data-close-modal="{{ $modalId }}">Close</button>
      </div>
    </div>
  </div>
