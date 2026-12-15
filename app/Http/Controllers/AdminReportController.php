<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Services\Money;
use App\Services\PixelforgeClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController
{
    public function __invoke(Request $request, PixelforgeClient $client): Response
    {
        abort_unless($request->user()->is_admin, 403);
        $today = CarbonImmutable::today('UTC');
        $dates = validator([
            'start_date' => $request->query('start_date', $today->subDays(29)->toDateString()),
            'end_date' => $request->query('end_date', $today->toDateString()),
        ], [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ])->validate();
        $start = CarbonImmutable::parse($dates['start_date'], 'UTC');
        $end = CarbonImmutable::parse($dates['end_date'], 'UTC');
        if ($start->diffInDays($end) > 91) {
            abort(422, 'Choose a range of at most 92 days.');
        }

        $providerDays = null;
        try {
            $usage = $client->usage($dates['start_date'], $dates['end_date']);
            $providerDays = collect($usage['data'])->mapWithKeys(fn($day) => [
                $day['date'] => Money::parseNanos($day['cost_usd']),
            ])->all();
        } catch (\Throwable $e) {
            report($e);
        }

        $rows = Generation::query()->with('user:id,name,email')
            ->where('status', 'succeeded')
            ->whereBetween('completed_at', [$start->startOfDay(), $end->endOfDay()])
            ->get();
        $byDay = [];
        foreach ($rows as $generation) {
            $day = $generation->completed_at->utc()->toDateString();
            $userId = $generation->user_id;
            $byDay[$day][$userId] ??= [
                'user' => $generation->user->name, 'email' => $generation->user->email,
                'count' => 0, 'cost' => 0, 'charge' => 0,
            ];
            $byDay[$day][$userId]['count']++;
            $byDay[$day][$userId]['cost'] += (int) $generation->provider_cost_nanos;
            $byDay[$day][$userId]['charge'] += (int) $generation->user_charge_picos;
        }
        $days = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $users = [];
            $cost = 0;
            $charge = 0;
            foreach ($byDay[$key] ?? [] as $row) {
                $cost += $row['cost'];
                $charge += $row['charge'];
                $users[] = [
                    'user' => $row['user'], 'email' => $row['email'], 'count' => $row['count'],
                    'provider_cost' => Money::formatNanos($row['cost']),
                    'credit_spend' => Money::formatUnits($row['charge']),
                    'profit' => Money::formatUnits($row['charge'] - $row['cost'] * 100),
                ];
            }
            $actual = $providerDays === null ? null : ($providerDays[$key] ?? null);
            $days[] = [
                'date' => $key, 'users' => $users,
                'local_cost' => Money::formatNanos($cost), 'credit_spend' => Money::formatUnits($charge),
                'provider_cost' => $actual === null ? null : Money::formatNanos($actual),
                'difference' => $actual === null ? null : Money::formatUnits(($cost - $actual) * 100),
                'profit' => Money::formatUnits($charge - ($actual ?? $cost) * 100),
            ];
        }

        return Inertia::render('AdminReport', [
            'dates' => $dates, 'days' => $days, 'providerAvailable' => $providerDays !== null,
        ]);
    }
}
