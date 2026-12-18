@props([
    'modalId',
    'records',
    'calculation',
    'pile',
    'firstRecord',
    'warehouseName',
    'pileNumber',
    'variety',
    'amrRateValue',
    'pmrRateValue',
    'reestablishment',
    'hasAmrTrials',
])
  <div id="{{ $modalId }}"
       class="amr-modal fixed inset-0 z-50 hidden items-center justify-center p-3 sm:p-4 bg-black/60 backdrop-blur-xs transition-opacity duration-200"
       role="dialog"
       tabindex="-1"
       aria-modal="true"
       aria-labelledby="{{ $modalId }}-title">
    <div class="relative w-full max-w-3xl rounded-xl border border-base-content/15 bg-base-100 shadow-2xl overflow-hidden max-h-[90vh] flex flex-col my-auto">

      <!-- Modal Header -->
      <div class="flex items-center justify-between border-b border-base-content/10 px-4 py-3 bg-base-200/50 shrink-0">
        <div>
          <h3 id="{{ $modalId }}-title" class="font-semibold text-base text-base-content flex items-center gap-1.5">
            <span class="icon-[tabler--calculator] size-4 text-primary"></span>
            AMR Statistical Evaluation &mdash; AMR Computation Breakdown
          </h3>
          <p class="text-xs text-base-content/60">
            {{ $warehouseName }} &bull; Pile {{ $pileNumber }} &bull; {{ $variety }}
          </p>
        </div>
        <button type="button"
                class="btn btn-ghost btn-circle btn-xs text-base-content/70 hover:text-base-content cursor-pointer"
                data-close-modal="{{ $modalId }}"
                aria-label="Close modal">
          <span class="icon-[tabler--x] size-4"></span>
        </button>
      </div>

      <!-- Modal Body -->
      <div class="p-4 space-y-4 overflow-y-auto text-xs">

        {{-- Status Alert Banner --}}
        @if ($calculation->isMriEstablished())
          <x-alert-box type="info" size="sm" icon="icon-[tabler--certificate]">
            <div>
              <span class="font-bold text-sm block">NFA Guideline C.3.10 — Stockpiles &lt; 50,000 kg (&lt; 1,000 bags)</span>
              <p class="mt-0.5 text-base-content/80">
                Piles with total quantity below 50,000 kg are exempt from commercial test milling. AMR is established directly by deducting the Milling Recovery Index (MRI) of up to 3.00% from PMR (PNS/BAFS 303:2020).
              </p>
            </div>
          </x-alert-box>

          {{-- MRI Computation Breakdown Card --}}
          <div class="bg-base-200/50 rounded-xl p-4 border border-base-content/10 space-y-3">
            <h4 class="text-xs font-bold uppercase tracking-wider text-base-content/70">Milling Recovery Index (MRI) Deduction Breakdown</h4>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
              <div class="bg-base-100 rounded-lg p-3 border border-base-content/10">
                <span class="text-xs text-base-content/60 block font-medium">1. Base PMR Rate</span>
                <span class="font-mono font-bold text-base-content text-base">{{ number_format((float) $calculation->pmrRate, 2) }}%</span>
                <span class="text-[10px] text-base-content/50 block mt-0.5">Potential Milling Recovery</span>
              </div>
              <div class="bg-base-100 rounded-lg p-3 border border-base-content/10">
                <span class="text-xs text-secondary block font-medium">2. Rate of MRI (Deduction)</span>
                <span class="font-mono font-bold text-secondary text-base">&minus;{{ number_format((float) $calculation->mriRate, 2) }}%</span>
                <span class="text-[10px] text-base-content/50 block mt-0.5">Standard Deduction (Max 3.00%)</span>
              </div>
              <div class="bg-primary/10 rounded-lg p-3 border border-primary/30">
                <span class="text-xs text-primary block font-bold">3. Established AMR</span>
                <span class="font-mono font-bold text-primary text-lg">{{ $calculation->getFormattedAmrRate() }}</span>
                <span class="text-[10px] text-primary/80 block mt-0.5">AMR = PMR &minus; MRI</span>
              </div>
            </div>
            @php
              $mriExplanation = $calculation->getMriRemarks() ?: ($records->first()?->mri_remarks ?? null);
            @endphp
            {{-- Explanation of the MRI Used (Positioned directly below the 3 cards in the highlighted area) --}}
            <div class="p-3 bg-base-100 rounded-lg border border-base-content/10 text-xs space-y-1">
              <div class="flex items-center gap-1.5 font-semibold text-base-content/80">
                <span class="icon-[tabler--file-description] size-4 text-primary shrink-0"></span>
                <span>Explanation of the MRI Used</span>
              </div>
              <p class="text-base-content/70 leading-relaxed pl-5.5 whitespace-pre-line">{{ $mriExplanation ?: 'No explanation provided.' }}</p>
            </div>
            <div class="p-2.5 bg-base-100 rounded-lg border border-base-content/10 text-xs text-base-content/70 flex items-center justify-between">
              <span>Formula: <strong>AMR (%) = PMR (%) &minus; MRI Rate (%)</strong></span>
              <span class="badge badge-soft badge-primary font-semibold">Valid C.3.10 Establishment</span>
            </div>
          </div>
        @elseif ($calculation->isValid)
          <x-alert-box type="primary" size="sm" icon="icon-[tabler--circle-check]" title="Calculation Valid:" :message="$calculation->statusMessage" />
        @elseif ($calculation->isInvalidOutliers())
          <x-alert-box type="error" size="sm" icon="icon-[tabler--alert-triangle]" title="Invalid — Outliers Detected:" :message="$calculation->statusMessage" />
        @else
          <x-alert-box type="neutral" size="sm" icon="icon-[tabler--clock]" title="Incomplete Trials:" :message="$calculation->statusMessage" />
        @endif

        @if (! $calculation->isMriEstablished())
        {{-- Statistical Summary Cards --}}
        <div>
          <h4 class="text-xs font-semibold uppercase tracking-wider text-base-content/60 mb-1.5">1. Statistical Distribution (±2% Tolerance)</h4>
          <div class="grid grid-cols-3 gap-2 text-center">
            <div class="bg-base-200/50 rounded-lg p-2 border border-base-content/10">
              <span class="text-xs text-base-content/60 block">Lower Limit (-2%)</span>
              <span class="font-mono font-semibold text-base-content text-sm">{{ $calculation->getFormattedLowerLimit() }}</span>
            </div>
            <div class="bg-base-200/50 rounded-lg p-2 border border-primary/20 bg-primary/5">
              <span class="text-xs text-primary block font-medium">Median Recovery</span>
              <span class="font-mono font-bold text-primary text-sm">{{ $calculation->getFormattedMedian() }}</span>
            </div>
            <div class="bg-base-200/50 rounded-lg p-2 border border-base-content/10">
              <span class="text-xs text-base-content/60 block">Upper Limit (+2%)</span>
              <span class="font-mono font-semibold text-base-content text-sm">{{ $calculation->getFormattedUpperLimit() }}</span>
            </div>
          </div>
          <p class="text-xs text-base-content/50 mt-1 italic text-center">
            Formula: Median = Trial 2 of 3 sorted recoveries &bull; Limits = Median &plusmn; 2%
          </p>
        </div>

        {{-- Trial Evaluation Breakdown Table --}}
        <div>
          <h4 class="text-xs font-semibold uppercase tracking-wider text-base-content/60 mb-1.5">2. Trial Evaluation &amp; Outlier Status</h4>
          <div class="overflow-x-auto border border-base-content/10 rounded-lg">
            <table class="table table-sm w-full text-sm">
              <thead class="bg-base-200/60 text-xs uppercase font-semibold text-base-content">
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
                    <td class="font-medium py-1 px-2">Trial {{ $trialRow['trial_number'] }}</td>
                    <td class="text-end font-mono py-1 px-2">{{ $trialRow['palay_input_kg'] !== null ? number_format((float) $trialRow['palay_input_kg'], 2) : '—' }}</td>
                    <td class="text-end font-mono py-1 px-2">{{ $trialRow['rice_recovery_kg'] !== null ? number_format((float) $trialRow['rice_recovery_kg'], 2) : '—' }}</td>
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
                    <td colspan="5" class="py-4 text-center text-base-content/60">No AMR trials entered yet for this pile.</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>
        @endif

        {{-- Final Result & Re-establishment Checks --}}
        <div class="bg-base-200/40 p-3 rounded-lg border border-base-content/10 space-y-2">
          <h4 class="text-xs font-semibold uppercase tracking-wider text-base-content/60">3. Final AMR Establishment &amp; Re-establishment Criteria</h4>
          <div class="flex items-center justify-between text-xs">
            <div>
              <p class="text-base-content/80">
                <span class="font-medium text-base-content">Valid Trials Used:</span> {{ $calculation->validTrialCount }} of 3
                @if ($calculation->outlierCount > 0)
                  <span class="text-secondary font-medium">({{ $calculation->outlierCount }} outlier excluded)</span>
                @endif
              </p>
              <p class="text-xs text-base-content/60">
                AMR = Arithmetic mean of valid commercial trials
              </p>
            </div>
            <div class="text-end">
              <span class="text-xs text-base-content/60 block">Computed AMR</span>
              <span class="text-xl font-bold font-mono text-primary leading-tight">{{ $calculation->getFormattedAmrRate() }}</span>
            </div>
          </div>

          <div class="pt-2 border-t border-base-content/10 space-y-1.5 text-xs">
            {{-- Check 1: 60.0% Benchmark --}}
            <div class="flex items-center justify-between">
              <div>
                <span class="text-base-content/80 font-medium">Benchmark Rule (AMR &gt; 60.0%):</span>
                <p class="text-xs text-base-content/60">Flagged if AMR is 60.0% or below</p>
              </div>
              @if ($amrRateValue !== null && $amrRateValue <= 60.0)
                <span class="badge badge-soft badge-secondary text-xs font-semibold py-0.5 px-2">
                  <span class="icon-[tabler--alert-circle] size-3.5 mr-1"></span>
                  AMR &le; 60.0% (Failed)
                </span>
              @elseif ($amrRateValue !== null)
                <span class="badge badge-soft badge-primary text-xs font-semibold py-0.5 px-2">
                  <span class="icon-[tabler--circle-check] size-3.5 mr-1"></span>
                  OK (&gt; 60.0%)
                </span>
              @else
                <span class="badge badge-soft badge-neutral text-xs py-0.5 px-2">—</span>
              @endif
            </div>

            {{-- Check 2: PMR vs AMR --}}
            @if ($pmrRateValue !== null)
              <div class="flex items-center justify-between">
                <div>
                  <span class="text-base-content/80 font-medium">Recovery Relationship (PMR &ge; AMR):</span>
                  <p class="text-xs text-base-content/60">PMR: {{ number_format($pmrRateValue, 2) }}% &bull; AMR: {{ $amrRateValue !== null ? number_format($amrRateValue, 2).'%' : '—' }}</p>
                </div>
                @if ($reestablishment['is_pmr_below_amr'])
                  <span class="badge badge-soft badge-secondary text-xs font-semibold py-0.5 px-2">
                    <span class="icon-[tabler--alert-circle] size-3.5 mr-1"></span>
                    PMR &lt; AMR (Failed)
                  </span>
                @elseif ($amrRateValue !== null)
                  <span class="badge badge-soft badge-primary text-xs font-semibold py-0.5 px-2">
                    <span class="icon-[tabler--circle-check] size-3.5 mr-1"></span>
                    OK (PMR &ge; AMR)
                  </span>
                @else
                  <span class="badge badge-soft badge-neutral text-xs py-0.5 px-2">—</span>
                @endif
              </div>

              {{-- Check 3: AMR Divergence Rule --}}
              <div class="flex items-center justify-between">
                <div>
                  <span class="text-base-content/80 font-medium">Spread Rule (AMR within 3.0% of PMR):</span>
                  @php
                    $diff = ($amrRateValue !== null) ? round($pmrRateValue - $amrRateValue, 4) : null;
                  @endphp
                  <p class="text-xs text-base-content/60">Spread (PMR - AMR): {{ $diff !== null ? number_format($diff, 2).' pts' : '—' }} (Max 3.0 pts)</p>
                </div>
                @if ($reestablishment['is_amr_divergent_from_pmr'])
                  <span class="badge badge-soft badge-secondary text-xs font-semibold py-0.5 px-2">
                    <span class="icon-[tabler--alert-circle] size-3.5 mr-1"></span>
                    AMR &lt; PMR by &gt; 3.0% (Failed)
                  </span>
                @elseif ($amrRateValue !== null)
                  <span class="badge badge-soft badge-primary text-xs font-semibold py-0.5 px-2">
                    <span class="icon-[tabler--circle-check] size-3.5 mr-1"></span>
                    OK (Spread &le; 3.0 pts)
                  </span>
                @else
                  <span class="badge badge-soft badge-neutral text-xs py-0.5 px-2">—</span>
                @endif
              </div>
            @endif

            {{-- Summary Re-establishment Determination --}}
            <div class="pt-2 border-t border-base-content/10 flex items-center justify-between">
              <span class="font-semibold text-base-content">Re-establishment Status:</span>
              @if (! $hasAmrTrials)
                <span class="badge badge-soft badge-neutral text-xs font-bold py-1 px-2.5">
                  <span class="icon-[tabler--clock] size-3.5 mr-1"></span>
                  PENDING AMR TRIALS (0/3)
                </span>
              @elseif ($reestablishment['requires_reestablishment'] || ($amrRateValue !== null && $amrRateValue <= 60.0))
                <span class="badge badge-soft badge-secondary text-xs font-bold py-1 px-2.5">
                  <span class="icon-[tabler--refresh] size-3.5 mr-1"></span>
                  RE-ESTABLISHMENT REQUIRED
                </span>
              @elseif ($calculation->isValid)
                <span class="badge badge-soft badge-primary text-xs font-bold py-1 px-2.5">
                  <span class="icon-[tabler--check] size-3.5 mr-1"></span>
                  ESTABLISHED / PASSED
                </span>
              @else
                <span class="badge badge-soft badge-neutral text-xs py-1 px-2.5">PENDING</span>
              @endif
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="border-t border-base-content/10 px-4 py-2.5 bg-base-200/30 flex justify-end gap-2 shrink-0">
        @if (! $hasAmrTrials)
          <a href="{{ route('records.create', ['type' => 'amr', 'pile_id' => $pile?->id]) }}" class="btn btn-secondary btn-sm">
            <span class="icon-[tabler--plus] size-4"></span>
            Add AMR Trials
          </a>
        @endif
        @if ($pile)
          <a href="{{ route('amr.breakdown.pile.pdf', $pile) }}" class="btn btn-outline btn-primary btn-sm" title="Download this AMR computation breakdown as PDF">
            <span class="icon-[tabler--file-type-pdf] size-4"></span>
            Generate PDF
          </a>
        @elseif ($firstRecord)
          <a href="{{ route('amr.breakdown.record.pdf', $firstRecord) }}" class="btn btn-outline btn-primary btn-sm" title="Download this AMR computation breakdown as PDF">
            <span class="icon-[tabler--file-type-pdf] size-4"></span>
            Generate PDF
          </a>
        @endif
        <button type="button" class="btn btn-soft btn-secondary btn-sm cursor-pointer" data-close-modal="{{ $modalId }}">Close</button>
      </div>
    </div>
  </div>
