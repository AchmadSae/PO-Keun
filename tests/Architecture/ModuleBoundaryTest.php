<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Enforces the module dependency rules from ADR-0001 by scanning `use`
 * statements and fully-qualified class references under app/.
 *
 * Modules are the directories under app/Domain: Platform, Core, Fnb, Retail, Shared.
 * Files outside app/Domain are reported as module "Legacy" until they move.
 *
 * Rule 7 is a ratchet: cross-context dependencies inside Core may exist, but the
 * count per "from->to" pair must not grow beyond tests/Architecture/core-context-baseline.json.
 * Regenerate the baseline only for an intentional, reviewed change:
 *     ARCH_WRITE_BASELINE=1 php artisan test --filter=ModuleBoundaryTest
 */
class ModuleBoundaryTest extends TestCase
{
    private const MODULES = ['Platform', 'Core', 'Fnb', 'Retail', 'Shared'];

    /**
     * Explicit exceptions to rule 2 (Platform must not import Core/Fnb/Retail).
     * Format: relative file path under app/ => [allowed module names]. Keep empty unless reviewed.
     */
    private const PLATFORM_ALLOWLIST = [];

    private const BASELINE_FILE = __DIR__.'/core-context-baseline.json';

    #[Test]
    public function core_fnb_retail_and_shared_do_not_import_platform(): void
    {
        $violations = [];
        foreach ($this->edges() as $edge) {
            if (in_array($edge['from'], ['Core', 'Fnb', 'Retail', 'Shared'], true) && $edge['to'] === 'Platform') {
                $violations[] = $this->describe($edge, 'must not import Platform');
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    #[Test]
    public function platform_does_not_import_business_modules(): void
    {
        $violations = [];
        foreach ($this->edges() as $edge) {
            if ($edge['from'] !== 'Platform' || ! in_array($edge['to'], ['Core', 'Fnb', 'Retail'], true)) {
                continue;
            }
            if (in_array($edge['to'], self::PLATFORM_ALLOWLIST[$edge['file']] ?? [], true)) {
                continue;
            }
            $violations[] = $this->describe($edge, 'Platform must not import business modules');
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    #[Test]
    public function core_does_not_import_fnb_or_retail(): void
    {
        $violations = [];
        foreach ($this->edges() as $edge) {
            if ($edge['from'] === 'Core' && in_array($edge['to'], ['Fnb', 'Retail'], true)) {
                $violations[] = $this->describe($edge, 'Core must not import vertical modules');
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    #[Test]
    public function fnb_and_retail_do_not_import_each_other(): void
    {
        $violations = [];
        foreach ($this->edges() as $edge) {
            $pair = [$edge['from'], $edge['to']];
            if ($pair === ['Fnb', 'Retail'] || $pair === ['Retail', 'Fnb']) {
                $violations[] = $this->describe($edge, 'F&B and Retail must not depend on each other');
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    #[Test]
    public function shared_imports_nothing_from_other_modules(): void
    {
        $violations = [];
        foreach ($this->edges() as $edge) {
            if ($edge['from'] === 'Shared' && $edge['to'] !== 'Shared') {
                $violations[] = $this->describe($edge, 'Shared must stay dependency-free');
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    #[Test]
    public function module_controllers_are_only_reached_from_their_own_module(): void
    {
        $violations = [];
        foreach ($this->edges() as $edge) {
            if ($edge['from'] === $edge['to'] || $edge['to'] === 'Legacy' || $edge['from'] === 'Legacy') {
                continue;
            }
            if (str_contains($edge['target'], '\\Http\\Controllers\\')) {
                $violations[] = $this->describe($edge, 'Controllers are internal to their module (route files excepted)');
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    #[Test]
    public function cross_context_dependencies_in_core_do_not_grow(): void
    {
        $current = [];
        foreach ($this->edges() as $edge) {
            if ($edge['from'] !== 'Core' || $edge['to'] !== 'Core') {
                continue;
            }
            if ($edge['fromContext'] === '' || $edge['toContext'] === '' || $edge['fromContext'] === $edge['toContext']) {
                continue;
            }
            $key = $edge['fromContext'].'->'.$edge['toContext'];
            $current[$key] = ($current[$key] ?? 0) + 1;
        }
        ksort($current);

        if (getenv('ARCH_WRITE_BASELINE') === '1') {
            file_put_contents(self::BASELINE_FILE, json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            $this->markTestSkipped('Baseline written to '.self::BASELINE_FILE);
        }

        $baseline = is_file(self::BASELINE_FILE)
            ? json_decode((string) file_get_contents(self::BASELINE_FILE), true, 512, JSON_THROW_ON_ERROR)
            : [];

        $grown = [];
        foreach ($current as $key => $count) {
            $allowed = $baseline[$key] ?? 0;
            if ($count > $allowed) {
                $grown[] = sprintf('%s: %d references (baseline %d)', $key, $count, $allowed);
            }
        }

        $this->assertSame([], $grown, "Cross-context dependencies in Core grew:\n".implode("\n", $grown));
    }

    /**
     * ADR-0005: vertical snapshots are child records owned by their vertical; Core neither
     * reads nor writes them. No Core file may name an F&B or Retail table (`fnb_*`, `retail_*`; the profile code `retail_store` is not a table).
     */
    #[Test]
    public function core_does_not_touch_vertical_snapshot_tables(): void
    {
        $coreDir = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Domain'.DIRECTORY_SEPARATOR.'Core';
        $offenders = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($coreDir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && preg_match('/[\'"`](fnb_\w+|retail_(?!store\b)\w+)/', (string) file_get_contents($file->getPathname()), $match)) {
                $offenders[] = substr($file->getPathname(), strlen($coreDir) + 1).': '.$match[0];
            }
        }

        $this->assertSame([], $offenders, "Core references vertical tables:\n".implode("\n", $offenders));
    }

    /**
     * @return list<array{file: string, from: string, fromContext: string, to: string, toContext: string, target: string}>
     */
    private function edges(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $appDir = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'app';
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($appDir, FilesystemIterator::SKIP_DOTS)
        );

        $pattern = '/App\\\\Domain\\\\(Platform|Core|Fnb|Retail|Shared)((?:\\\\\w+)*)/';
        $edges = [];

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($appDir) + 1));
            [$from, $fromContext] = $this->moduleOf($relative);
            $content = (string) file_get_contents($file->getPathname());

            if (! preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $remainder = ltrim($match[2], '\\');
                $toContext = $remainder === '' ? '' : explode('\\', $remainder)[0];
                $toModule = $match[1];

                // Modules importing their own sub-namespace are not edges.
                if ($from === $toModule && ($fromContext === '' || $fromContext === $toContext)) {
                    continue;
                }

                $edges[] = [
                    'file' => $relative,
                    'from' => $from,
                    'fromContext' => $fromContext,
                    'to' => $toModule,
                    'toContext' => $toContext,
                    'target' => 'App\\Domain\\'.$toModule.$match[2],
                ];
            }
        }

        return $cache = $edges;
    }

    /**
     * @return array{0: string, 1: string} module name and context (Core only, else '')
     */
    private function moduleOf(string $relative): array
    {
        $parts = explode('/', $relative);
        if (($parts[0] ?? '') !== 'Domain' || ! in_array($parts[1] ?? '', self::MODULES, true)) {
            return ['Legacy', ''];
        }

        $module = $parts[1];
        $context = ($module === 'Core' && count($parts) > 3) ? $parts[2] : '';

        return [$module, $context];
    }

    private function describe(array $edge, string $rule): string
    {
        return sprintf('%s [%s] imports %s — %s', $edge['file'], $edge['from'], $edge['target'], $rule);
    }
}
