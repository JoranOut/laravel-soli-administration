<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Pest\Browser\Api\On;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
 * On a visited browser page: no visible button, link or form control may end past the right
 * edge of the viewport, and the document may not scroll horizontally. Measures bounding rects
 * because the app layout clips overflow (`overflow-x-hidden`), which hides it from scrollWidth.
 * An element inside a horizontally scrolling container (table wrapper, tab bar) is judged by
 * that container's right edge instead of its own.
 */
expect()->extend('toFitViewportWidth', function () {
    $report = $this->value->script(<<<'JS'
        async () => {
            const deadline = Date.now() + 5000;
            while (!document.querySelector('#app > *') && Date.now() < deadline) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
            await document.fonts.ready;
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));

            const viewport = document.documentElement.clientWidth;
            const tolerance = 1;
            const describe = (el) => {
                const label = (el.innerText || el.value || el.getAttribute('aria-label') || el.getAttribute('name') || '').trim();
                const cls = typeof el.className === 'string' ? el.className : '';

                return `<${el.tagName.toLowerCase()}${cls ? ` class="${cls.slice(0, 80)}"` : ''}> "${label.slice(0, 40)}"`;
            };
            const scrollContainer = (el) => {
                for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
                    if (['auto', 'scroll'].includes(getComputedStyle(node).overflowX)) {
                        return node;
                    }
                }

                return null;
            };

            const offenders = [];
            const selector = 'a[href], button, input:not([type="hidden"]), select, textarea, [role="button"], [role="link"], [role="tab"], [role="combobox"], [role="checkbox"]';

            for (const el of document.querySelectorAll(selector)) {
                const rect = el.getBoundingClientRect();
                if (rect.width === 0 || rect.height === 0 || !el.checkVisibility({ visibilityProperty: true })) {
                    continue;
                }

                const container = scrollContainer(el);
                const right = container ? container.getBoundingClientRect().right : rect.right;
                if (right > viewport + tolerance) {
                    offenders.push(`${describe(el)} ends at ${Math.round(right)}px` + (container ? ` (its scroll container ${describe(container)})` : ''));
                }
            }

            const scrollWidth = document.documentElement.scrollWidth;

            return {
                viewport,
                scrollWidth,
                documentScrolls: scrollWidth > viewport + tolerance,
                offenders: [...new Set(offenders)],
            };
        }
        JS);

    $problems = $report['offenders'];
    if ($report['documentScrolls']) {
        array_unshift($problems, "document scrolls horizontally (scrollWidth {$report['scrollWidth']}px)");
    }

    expect($problems)->toBeEmpty(
        "Page does not fit a {$report['viewport']}px wide viewport:\n- ".implode("\n- ", $problems),
    );

    return $this;
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Visits the URL on the plugin's mobile preset: a 375px wide touch viewport.
 */
function visitOnPhone(string $url): On
{
    return visit($url)->on()->mobile();
}
