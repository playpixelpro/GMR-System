<?php

namespace App\Services;

class PendingMillingRemarks
{
    /**
     * @param  list<string>  $recoveryReasons
     * @return list<string>
     */
    public static function forCalculation(
        AmrCalculationResult|PmrCalculationResult $calculation,
        array $recoveryReasons,
        bool $needsMri = false,
    ): array {
        $remarks = [];
        $outliers = [];

        foreach ($calculation->trials as $trial) {
            if ($trial['is_outlier']) {
                $outliers[] = $trial['trial_number'];
            }
        }

        if (count($outliers) === 1) {
            $remarks[] = "Outlier excluded (trial {$outliers[0]}).";
        } elseif ($outliers !== []) {
            $remarks[] = 'Outliers excluded (trials '.implode(', ', $outliers).').';
        }

        if ($needsMri) {
            $remarks[] = 'MRI establishment required.';
        } elseif ($calculation->isIncomplete()) {
            $remarks[] = $calculation->statusLabel.'.';
        } elseif ($calculation->isInvalidOutliers()) {
            $remarks[] = "Retest required. Valid trials remaining: {$calculation->validTrialCount}.";
        } elseif ($calculation instanceof PmrCalculationResult && $calculation->isHistoricalLegacy()) {
            $remarks[] = $calculation->statusMessage;
        }

        if ($calculation instanceof PmrCalculationResult
            && $calculation->coefficientOfVariation !== null
            && $calculation->coefficientOfVariation > $calculation->maxCvThreshold
        ) {
            $remarks[] = "CV of {$calculation->getFormattedCv()} exceeds the {$calculation->maxCvThreshold}% limit.";
        } elseif ($calculation instanceof PmrCalculationResult && $calculation->isInvalidCv()) {
            $remarks[] = 'CV could not be calculated.';
        }

        $remarks = [...$remarks, ...$recoveryReasons];

        return $remarks === [] ? ['Awaiting RMEC action.'] : $remarks;
    }
}
