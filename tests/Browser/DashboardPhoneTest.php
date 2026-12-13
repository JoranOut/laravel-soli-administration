<?php

use App\Models\InstrumentFamilie;
use App\Models\InstrumentSoort;
use App\Models\Onderdeel;
use App\Models\Relatie;
use App\Models\RelatieInstrument;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $onderdelen = collect(range(1, 25))->map(fn (int $i) => Onderdeel::factory()->create([
        'naam' => sprintf('Testorkest %02d', $i),
        'type' => 'muziekgroep',
    ]));
    $familie = InstrumentFamilie::create(['naam' => 'Testfamilie']);

    foreach (range(1, 30) as $i) {
        $onderdeel = $onderdelen[$i % 25];
        $relatie = Relatie::factory()->create();
        $relatie->onderdelen()->attach($onderdeel->id, ['van' => now()->subYears(3)->toDateString()]);

        RelatieInstrument::create([
            'relatie_id' => $relatie->id,
            'onderdeel_id' => $onderdeel->id,
            'instrument_soort_id' => InstrumentSoort::create([
                'naam' => sprintf('Testinstrument %02d', $i),
                'instrument_familie_id' => $familie->id,
            ])->id,
        ]);
    }

    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

test('the dashboard charts and stat cards are readable on a phone', function () {
    $page = visitOnPhone('/dashboard');
    $page->assertNoJavaScriptErrors();

    $layout = $page->script(<<<'JS'
        async () => {
            const deadline = Date.now() + 3500;
            while (document.querySelectorAll('.recharts-cartesian-axis-tick-value').length < 30 && Date.now() < deadline) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
            await new Promise((resolve) => setTimeout(resolve, 300));

            const charts = [...document.querySelectorAll('[data-slot="chart"]')];
            const occupancy = charts.find((chart) => chart.textContent.includes('Testorkest'));
            const instruments = charts.find((chart) => chart.textContent.includes('Testinstrument'));

            const labels = [...instruments.querySelectorAll('.recharts-cartesian-axis-tick-value')]
                .filter((text) => text.textContent.startsWith('Testinstrument'))
                .map((text) => text.getBoundingClientRect());
            const overlaps = labels.filter((a, i) => labels.slice(i + 1).some((b) =>
                a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1,
            )).length;

            const statCards = [...document.querySelectorAll('[data-slot="card"]')]
                .find((card) => card.parentElement.children.length === 4)
                .parentElement.children;
            const tops = [...statCards].map((card) => Math.round(card.getBoundingClientRect().top));

            return {
                plotHeight: occupancy.querySelector('.recharts-cartesian-grid')?.getBoundingClientRect().height ?? 0,
                labelCount: labels.length,
                overlaps,
                tops,
            };
        }
    JS);

    expect($layout['plotHeight'])->toBeGreaterThanOrEqual(200)
        ->and($layout['labelCount'])->toBe(30)
        ->and($layout['overlaps'])->toBe(0)
        ->and($layout['tops'][0])->toBe($layout['tops'][1])
        ->and($layout['tops'][2])->toBe($layout['tops'][3])
        ->and($layout['tops'][2])->toBeGreaterThan($layout['tops'][0]);
    expect($page)->toFitViewportWidth();
});
