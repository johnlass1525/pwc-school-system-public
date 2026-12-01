<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\DiscountBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\EducationalAssistance;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Registrar\Models\Enrollment;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Fee adjustments as on the old Fee adjustments page: a discount / scholarship is a percent (usually from an
 * educational assistance) of the tuition fee, or of tuition + miscellaneous fees; the amount is worked out from
 * the term's saved assessment. Added charges and refunds keep an amount.
 */
class FeeAdjustmentService
{
    /**
     * From the saved assessment: tuition (tuition fees and fees set as tuition), misc, and other charges (the rest).
     *
     * @return array{tuition: float, misc: float, other: float}|null
     */
    public function fees(Enrollment $enrollment): ?array
    {
        $assessment = Assessment::query()->with('lines')->where('enrollment_id', $enrollment->id)->first();
        if (! $assessment) {
            return null;
        }
        $tuition = round((float) $assessment->tuition_total, 2);
        $misc = round((float) $assessment->lines->filter(fn ($l) => $l->category === FeeCategory::Miscellaneous && ! $l->counts_as_tuition)->sum('amount'), 2);

        return [
            'tuition' => $tuition,
            'misc' => $misc,
            'other' => round((float) $assessment->gross - $tuition - $misc, 2),
        ];
    }

    public function base(Enrollment $enrollment, DiscountBasis $basis): float
    {
        $fees = $this->fees($enrollment) ?? ['tuition' => 0.0, 'misc' => 0.0, 'other' => 0.0];

        return round(match ($basis) {
            DiscountBasis::Tuition => $fees['tuition'],
            DiscountBasis::TuitionAndMisc => $fees['tuition'] + $fees['misc'],
            DiscountBasis::TuitionMiscAndOther => $fees['tuition'] + $fees['misc'] + $fees['other'],
            DiscountBasis::Misc => $fees['misc'],
        }, 2);
    }

    /** @return Collection<int, FeeAdjustment> discounts / scholarships already on the term */
    public function discounts(Enrollment $enrollment, ?int $except = null): Collection
    {
        return FeeAdjustment::query()->with('assistance')->where('enrollment_id', $enrollment->id)
            ->whereIn('type', [AdjustmentType::Discount, AdjustmentType::Scholarship])
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->orderBy('id')->get();
    }

    /**
     * Totals as on the old page: tuition fee, miscellaneous fee, total tuition fee, discount (all discounts with the
     * new one), total amount payable.
     *
     * @return array{assessed: bool, tuition: float, misc: float, total: float, discount: float, payable: float}
     */
    public function summary(Enrollment $enrollment, float $newDiscount = 0, ?int $except = null): array
    {
        $fees = $this->fees($enrollment);
        $tuition = $fees['tuition'] ?? 0.0;
        $misc = $fees['misc'] ?? 0.0;
        $discount = round($this->discounts($enrollment, $except)->sum('amount') + $newDiscount, 2);

        return [
            'assessed' => $fees !== null,
            'tuition' => $tuition,
            'misc' => $misc,
            'total' => round($tuition + $misc, 2),
            'discount' => $discount,
            'payable' => round($tuition + $misc - $discount, 2),
        ];
    }

    /** Amount of a percent of the basis. */
    public function amountFor(Enrollment $enrollment, float $percent, DiscountBasis $basis): float
    {
        return round($this->base($enrollment, $basis) * $percent / 100, 2);
    }

    /**
     * Complete the form data before saving: from the educational assistance (type, percent, basis, description),
     * and the amount from the percent for discounts / scholarships.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepare(array $data, ?FeeAdjustment $record = null): array
    {
        $enrollment = Enrollment::query()->findOrFail($data['enrollment_id'] ?? $record?->enrollment_id);
        $assistance = filled($data['educational_assistance_id'] ?? null) ? EducationalAssistance::query()->find($data['educational_assistance_id']) : null;
        if ($assistance) {
            $data['type'] = $assistance->type->value;
            $data['percent'] = $assistance->isFixed() ? null : (float) $assistance->percent;
            $data['basis'] = $assistance->basis->value;
            $data['description'] = filled($data['description'] ?? null) ? $data['description'] : trim($assistance->name.($assistance->sub_assistance ? " - {$assistance->sub_assistance}" : ''));

            // A fixed-amount type (e.g. Early Bird Php 250): that amount, at most the fees it is on.
            if ($assistance->isFixed()) {
                if (! $this->fees($enrollment)) {
                    throw ValidationException::withMessages(['enrollment_id' => 'This semester is not assessed yet. Save the assessment first.']);
                }
                $data['amount'] = round(min((float) $assistance->fixed_amount, $this->base($enrollment, $assistance->basis)), 2);
                if ($data['amount'] <= 0) {
                    throw ValidationException::withMessages(['educational_assistance_id' => 'The assessment has no '.mb_strtolower($assistance->basis->getLabel()).' to discount.']);
                }

                return $data;
            }
        }

        $type = $data['type'] instanceof AdjustmentType ? $data['type'] : AdjustmentType::from((string) $data['type']);
        if (! $type->isCredit()) {
            $data['percent'] = null;
            $data['basis'] = null;
            if ((float) ($data['amount'] ?? 0) <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter the amount of the charge or refund.']);
            }

            return $data;
        }

        $percent = (float) ($data['percent'] ?? 0);
        if ($percent <= 0 || $percent > 100) {
            throw ValidationException::withMessages(['percent' => 'Enter the percent (above 0, up to 100).']);
        }
        if (! $this->fees($enrollment)) {
            throw ValidationException::withMessages(['enrollment_id' => 'This semester is not assessed yet. Save the assessment first; the discount is a percent of its fees.']);
        }

        $basis = ($data['basis'] ?? null) instanceof DiscountBasis ? $data['basis'] : (DiscountBasis::tryFrom((string) ($data['basis'] ?? '')) ?? DiscountBasis::Tuition);
        $data['basis'] = $basis->value;
        $data['amount'] = $this->amountFor($enrollment, $percent, $basis);
        if ($data['amount'] <= 0) {
            throw ValidationException::withMessages(['percent' => 'The assessment has no '.mb_strtolower($basis->getLabel()).' to discount.']);
        }
        if (blank($data['description'] ?? null)) {
            $data['description'] = rtrim(rtrim(number_format($percent, 4), '0'), '.').'% '.$type->getLabel();
        }

        return $data;
    }
}
