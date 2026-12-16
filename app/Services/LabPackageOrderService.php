<?php

namespace App\Services;

use App\Models\LabPackage;
use App\Models\PackageSale;
use App\Models\Test;
use App\Models\TestHmoPrice;
use App\Models\TestHospitalPrice;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class LabPackageOrderService
{
    /**
     * Build priced order lines from standalone tests + packages.
     *
     * @param  array<int>  $standaloneTestIds
     * @param  array<int>  $packageIds
     * @return array{
     *   lines: list<array{test: Test, price: float, package: ?LabPackage, list_price: float}>,
     *   packages: Collection<int, array{package: LabPackage, price: float, test_ids: list<int>}>,
     *   total_price: float
     * }
     */
    public function buildLines(
        array $standaloneTestIds,
        array $packageIds,
        string $patientType,
        ?int $hmoId = null,
        ?int $hospitalId = null,
    ): array {
        $packageIds = array_values(array_unique(array_filter(array_map('intval', $packageIds))));
        $standaloneTestIds = array_values(array_unique(array_filter(array_map('intval', $standaloneTestIds))));

        $packages = LabPackage::query()
            ->where('is_active', true)
            ->whereIn('id', $packageIds)
            ->with(['items.test.hmoPrices', 'items.test.hospitalPrices'])
            ->get()
            ->keyBy('id');

        if (count($packageIds) !== $packages->count()) {
            throw new InvalidArgumentException('One or more selected packages are missing or inactive.');
        }

        $claimedTestIds = [];
        $packagePlans = collect();
        $lines = [];

        foreach ($packageIds as $packageId) {
            /** @var LabPackage $package */
            $package = $packages->get($packageId);
            $members = $package->items
                ->map(fn ($item) => $item->test)
                ->filter(fn ($test) => $test && $test->is_active && !$test->is_group)
                ->values();

            if ($members->isEmpty()) {
                throw new InvalidArgumentException("Package \"{$package->name}\" has no active tests.");
            }

            $overlap = $members->pluck('id')->intersect($claimedTestIds);
            if ($overlap->isNotEmpty()) {
                throw new InvalidArgumentException(
                    'The same test appears in more than one selected package. Remove the duplicate package or edit package contents.'
                );
            }

            $packagePrice = $this->resolvePackagePrice($package, $patientType, $hmoId, $hospitalId);
            $allocations = $this->allocatePackagePrice($members, $packagePrice, $patientType, $hmoId, $hospitalId);

            $testIds = [];
            foreach ($members as $test) {
                $claimedTestIds[] = $test->id;
                $testIds[] = $test->id;
                $listPrice = $this->resolveTestListPrice($test, $patientType, $hmoId, $hospitalId);
                $lines[] = [
                    'test' => $test,
                    'price' => $allocations[$test->id],
                    'list_price' => $listPrice,
                    'package' => $package,
                ];
            }

            $packagePlans->put($package->id, [
                'package' => $package,
                'price' => $packagePrice,
                'test_ids' => $testIds,
            ]);
        }

        $standaloneIds = array_values(array_diff($standaloneTestIds, $claimedTestIds));
        $standaloneTests = Test::query()
            ->where('is_active', true)
            ->where('is_group', false)
            ->whereIn('id', $standaloneIds)
            ->with(['hmoPrices', 'hospitalPrices'])
            ->get()
            ->keyBy('id');

        if (count($standaloneIds) !== $standaloneTests->count()) {
            throw new InvalidArgumentException('One or more selected tests are missing or inactive.');
        }

        foreach ($standaloneIds as $testId) {
            $test = $standaloneTests->get($testId);
            $price = $this->resolveTestListPrice($test, $patientType, $hmoId, $hospitalId);
            $lines[] = [
                'test' => $test,
                'price' => $price,
                'list_price' => $price,
                'package' => null,
            ];
        }

        if (empty($lines)) {
            throw new InvalidArgumentException('Select at least one test or package.');
        }

        $totalPrice = array_sum(array_map(fn ($line) => $line['price'], $lines));

        return [
            'lines' => $lines,
            'packages' => $packagePlans,
            'total_price' => round($totalPrice, 2),
        ];
    }

    public function resolvePackagePrice(
        LabPackage $package,
        string $patientType,
        ?int $hmoId = null,
        ?int $hospitalId = null,
    ): float {
        if ($patientType === 'hmo') {
            return (float) ($package->price_hmo ?: $package->price_walk_in);
        }

        if ($patientType === 'referred') {
            return (float) ($package->price_doctor_referred ?: $package->price_walk_in);
        }

        return (float) $package->price_walk_in;
    }

    public function resolveTestListPrice(
        Test $test,
        string $patientType,
        ?int $hmoId = null,
        ?int $hospitalId = null,
    ): float {
        $price = (float) $test->price_walk_in;

        if ($patientType === 'hmo' && $hmoId) {
            $hmoPrice = $test->relationLoaded('hmoPrices')
                ? $test->hmoPrices->firstWhere('hmo_id', $hmoId)
                : TestHmoPrice::where('test_id', $test->id)->where('hmo_id', $hmoId)->first();

            $price = $hmoPrice
                ? (float) $hmoPrice->price
                : (float) ($test->price_hmo ?: $test->price_walk_in);
        } elseif ($patientType === 'referred') {
            $hospitalPrice = null;
            if ($hospitalId) {
                $hospitalPrice = $test->relationLoaded('hospitalPrices')
                    ? $test->hospitalPrices->firstWhere('hospital_id', $hospitalId)
                    : TestHospitalPrice::where('test_id', $test->id)->where('hospital_id', $hospitalId)->first();
            }
            $price = $hospitalPrice
                ? (float) $hospitalPrice->price
                : (float) ($test->price_doctor_referred ?: $test->price_walk_in);
        }

        return round($price, 2);
    }

    /**
     * Spread package price across members using each member's list price as weight.
     *
     * @param  Collection<int, Test>  $members
     * @return array<int, float> test_id => allocated price
     */
    public function allocatePackagePrice(
        Collection $members,
        float $packagePrice,
        string $patientType,
        ?int $hmoId = null,
        ?int $hospitalId = null,
    ): array {
        $weights = [];
        $weightSum = 0.0;

        foreach ($members as $test) {
            $weight = max(0.01, $this->resolveTestListPrice($test, $patientType, $hmoId, $hospitalId));
            $weights[$test->id] = $weight;
            $weightSum += $weight;
        }

        $allocated = [];
        $running = 0.0;
        $ids = array_keys($weights);
        $lastId = end($ids);

        foreach ($weights as $testId => $weight) {
            if ($testId === $lastId) {
                $allocated[$testId] = round($packagePrice - $running, 2);
            } else {
                $share = round(($packagePrice * ($weight / $weightSum)), 2);
                $allocated[$testId] = $share;
                $running += $share;
            }
        }

        return $allocated;
    }

    public function createPackageSale(
        LabPackage $package,
        int $patientId,
        string $orderNumber,
        float $price,
        float $discount,
        float $amountPaid,
        string $paymentStatus,
        int $labId,
    ): PackageSale {
        return PackageSale::create([
            'lab_id' => $labId,
            'lab_package_id' => $package->id,
            'patient_id' => $patientId,
            'order_number' => $orderNumber,
            'price' => $price,
            'discount' => $discount,
            'amount_paid' => $amountPaid,
            'payment_status' => $paymentStatus,
        ]);
    }
}
