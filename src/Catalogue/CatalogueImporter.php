<?php

namespace App\Catalogue;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Writes the catalogue's files from the repositories (RepositoryScanner) and
 * the releases Packagist serves (PackagistReader):
 * catalog/<family>.yaml, one per family, and config/documentation.yaml, the
 * commit each package's docs/ is read at.
 *
 * What a maintainer wrote by hand is kept: a family's phrase and text, and
 * a documentation version already pinned (its ref moves only with $pin, an
 * explicit and reviewed change - a moving branch never rewrites published
 * documentation by itself).
 */
class CatalogueImporter
{
    public function __construct(
        private readonly RepositoryScanner $scanner,
        #[Autowire('%app.catalog_dir%')] private readonly string $catalogDir,
        #[Autowire('%app.documentation_file%')] private readonly string $documentationFile,
        #[Autowire('%kernel.project_dir%/translations')] private readonly string $translationsDir,
        // Null: Packagist is not asked, each entry keeps the version and the abandoned flag it had.
        private readonly ?PackagistReader $packagist = null,
    ) {
    }

    /**
     * @return array{families: int, packages: int, documented: int, pinned: int, released: int, unanswered: list<string>, skipped: list<string>, merged: list<string>, reserved: list<string>}
     */
    public function import(bool $pin = false): array
    {
        $scanned = $this->scanner->scan();
        $report = ['families' => 0, 'packages' => 0, 'documented' => 0, 'pinned' => 0, 'released' => 0, 'unanswered' => [], 'skipped' => [], 'merged' => [], 'reserved' => []];

        $byFamily = [];
        foreach ($scanned as $name => $package) {
            // A family merged into another (Families::MERGED): its packages are the successor's, its own are archived.
            if (isset(Families::MERGED[$package->family ?? ''])) {
                $report['merged'][] = $name;
                unset($scanned[$name]);
                continue;
            }
            // A name reserved, nothing released yet (its composer.json's keyword "reserved"): config/apis.yaml shows it
            // as reserved; the catalogue lists packages.
            if (\in_array(Families::RESERVED_KEYWORD, $package->keywords, true)) {
                $report['reserved'][] = $name;
                unset($scanned[$name]);
                continue;
            }
            // Only what anyone can read: a package whose repository is not public on GitHub stays out.
            if (null === $package->repository) {
                $report['skipped'][] = $name;
                continue;
            }
            $byFamily[self::fileOf($package)][$name] = $package;
        }
        ksort($byFamily);

        // What Packagist serves: the latest stable release of each Composer package, and whether it is abandoned.
        $composerNames = [];
        foreach ($byFamily as $packages) {
            foreach (array_keys($packages) as $name) {
                if (!str_starts_with($name, '@')) {
                    $composerNames[] = $name;
                }
            }
        }
        $released = null !== $this->packagist ? $this->packagist->read($composerNames) : [];

        $documentation = is_file($this->documentationFile) ? (array) (Yaml::parseFile($this->documentationFile)['packages'] ?? []) : [];
        $documented = [];

        if (!is_dir($this->catalogDir)) {
            mkdir($this->catalogDir, 0o775, true);
        }
        foreach (array_keys(Families::MERGED) as $merged) {
            if (is_file($this->catalogDir.'/'.$merged.'.yaml')) {
                unlink($this->catalogDir.'/'.$merged.'.yaml');
            }
        }
        foreach ($byFamily as $family => $packages) {
            $file = $this->catalogDir.'/'.$family.'.yaml';
            $existing = is_file($file) ? (array) Yaml::parseFile($file) : [];
            $entries = [];
            foreach ($packages as $name => $package) {
                $before = (array) ($existing['packages'][$name] ?? []);
                $packagist = $released[$name] ?? null;
                if (null !== $this->packagist && !str_starts_with($name, '@') && null === $packagist) {
                    $report['unanswered'][] = $name;
                }
                // Packagist's answer; without one, what the entry said before.
                $version = null !== $packagist ? $packagist['version'] : ($before['version'] ?? null);
                $abandoned = null !== $packagist ? $packagist['abandoned'] : ($before['abandoned'] ?? false);
                // A package its own composer.json calls abandoned (keyword "abandoned") is, before Packagist says so.
                if (false === $abandoned && \in_array('abandoned', $package->keywords, true)) {
                    $abandoned = true;
                }
                $report['released'] += null !== $version ? 1 : 0;
                [$verification, $note] = null !== $package->readme ? Verification::read($package->readme) : [Verification::Unstated, null];
                $key = Package::keyOf($name);
                // A package renamed, its old name a `replace` (omnibase/blog, now omnipack/blog): its manual moves to
                // its new key with its series, and lists the old name (`formerly`), whose addresses redirect to it.
                if (!isset($documentation[$key])) {
                    foreach ($package->replaces as $former) {
                        $previous = $documentation[Package::keyOf($former)] ?? null;
                        if (\is_array($previous) && $former === ($previous['package'] ?? null)) {
                            $documentation[$key] = ['package' => $name, 'formerly' => array_values(array_unique([...(array) ($previous['formerly'] ?? []), $former]))] + $previous;
                            break;
                        }
                    }
                }
                $fromDocs = $package->docPages > 0 && null !== $package->head;
                // A manual written by hand in config/documentation.yaml for a package without a docs/ folder (its
                // README and changelog, `path: ''`): kept as it is, never moved by --pin.
                $byHand = !$fromDocs && isset($documentation[$key]) ? (array) $documentation[$key] : null;
                $entry = array_filter([
                    'kind' => $package->tier->kind(),
                    'description' => $package->description,
                    'license' => $package->license,
                    'keywords' => $package->keywords ?: null,
                    'repository' => $package->repository,
                    'branch' => $package->branch,
                    'version' => $version,
                    'abandoned' => false !== $abandoned ? $abandoned : null,
                    'requires' => array_values(array_filter($package->requires, static fn (string $r): bool => isset($scanned[$r]))) ?: null,
                    'verification' => $verification->value,
                    'verification_note' => $note,
                    'docs' => $fromDocs || null !== $byHand ? true : null,
                ], static fn ($v): bool => null !== $v);
                $entries[$name] = $entry;

                if ($fromDocs && null !== $package->branch) {
                    $documented[$key] = self::pinned($documentation[$key] ?? null, $name, $package, $pin, $report);
                } elseif (null !== $byHand) {
                    $documented[$key] = $byHand;
                }
            }

            $data = [
                'family' => $family,
                'phrase' => $existing['phrase'] ?? $this->translated($family, 'phrase'),
                'text' => $existing['text'] ?? $this->translated($family, 'text'),
                'packages' => $entries,
            ];
            file_put_contents($file, self::header($family).Yaml::dump(array_filter($data, static fn ($v): bool => [] !== $v), 6, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK));
            ++$report['families'];
            $report['packages'] += \count($entries);
        }

        ksort($documented);
        $report['documented'] = \count($documented);
        file_put_contents($this->documentationFile, <<<'YAML'
            # The documentation each package publishes in its own repository (its docs/
            # folder), read by the website at an immutable commit. Each package has its
            # own version series; a series names the branch it follows and the commit it
            # is read at. Every ref is the head of a published branch (origin/<branch>)
            # when it was pinned - `pinned: branch-head` (a series read at a release tag
            # would say `pinned: tag`). A package with several maintained series
            # (release branches such as 3.x and 4.x, each with a docs/ folder) lists
            # each; `default` is the current one, the others are shown
            # with a notice and kept out of search engines' indexes.
            #
            #   bin/console app:catalog:import          new packages and series, pinned refs kept
            #   bin/console app:catalog:import --pin    every series moved to its branch's head
            #   bin/console app:docs:fetch              the docs/ folders at these refs, into var/docs
            #
            # A series is named after its branch, or by hand after its releases (2.x on
            # main): the import moves the one that follows the package's branch. A series
            # renamed so lists its former names, `formerly: [main]`: their addresses
            # redirect, page by page, to it. A package renamed lists its former names too
            # (`formerly: [omnibase/blog]`, from its composer.json's `replace` when the
            # import moved its manual): the addresses under its former key redirect to it.
            # A series kept for history keeps its ref: add it by hand, with its tag or commit,
            # without a branch when its branch now carries a later series.
            # A package without a docs/ folder can have its manual added by hand, `path: ''`:
            # its README and changelog at that commit; the import keeps it as it is.

            YAML.Yaml::dump(['packages' => $documented], 6, 2));

        return $report;
    }

    /**
     * @param array<string, mixed>|null $existing
     * @param array<string, mixed>      $report
     *
     * @return array<string, mixed>
     */
    private static function pinned(?array $existing, string $name, ScannedPackage $package, bool $pin, array &$report): array
    {
        $versions = (array) ($existing['versions'] ?? []);
        // The series that follows the package's branch: named after it, or named by hand after its releases
        // (omnibase/admin's 2.x on main); the import adds one named after the branch only when none follows it.
        $series = $package->branch;
        if (!isset($versions[$series])) {
            foreach ($versions as $key => $source) {
                if ($package->branch === (string) (((array) $source)['branch'] ?? '')) {
                    $series = (string) $key;
                    break;
                }
            }
        }
        $current = $versions[$series] ?? null;
        if (null === $current || ($pin && ($current['ref'] ?? null) !== $package->head)) {
            // What the series says besides (its former names, `formerly`) is kept.
            $versions[$series] = ['branch' => $package->branch, 'ref' => $package->head, 'pinned' => 'branch-head', 'path' => 'docs/'] + array_diff_key((array) $current, ['branch' => 0, 'ref' => 0, 'pinned' => 0, 'path' => 0]);
            ++$report['pinned'];
        }

        return array_filter([
            'package' => $name,
            // The names the package was published under before (its manual's former addresses redirect to it).
            'formerly' => $existing['formerly'] ?? null,
            'repository' => $package->repository,
            // The package's own website, written by hand: kept.
            'website' => $existing['website'] ?? null,
            'default' => $existing['default'] ?? $series,
            'versions' => $versions,
        ], static fn (mixed $value): bool => null !== $value);
    }

    /** The file a package is listed in: its family's, the bridges', the libraries'. */
    private static function fileOf(ScannedPackage $package): string
    {
        return match ($package->tier) {
            Tier::Bridge => 'omnibridge',
            Tier::Library => 'libraries',
            default => $package->family ?? 'other',
        };
    }

    /** @return array<string, string> locale => the sentence the translations had for the family */
    private function translated(string $family, string $key): array
    {
        $out = [];
        foreach (['en', 'fr'] as $locale) {
            $file = $this->translationsDir.'/messages+intl-icu.'.$locale.'.yaml';
            $value = is_file($file) ? (Yaml::parseFile($file)['families'][$family][$key] ?? null) : null;
            if (\is_string($value)) {
                $out[$locale] = $value;
            }
        }

        return $out;
    }

    private static function header(string $family): string
    {
        return <<<YAML
            # The {$family} entry of the Omnisense catalogue. Written by `bin/console
            # app:catalog:import` from the packages' repositories; the phrase and the
            # text are the site's own, edited here. Each package: its kind, what its
            # composer.json says, its GitHub repository and development branch, its
            # latest stable release on Packagist (`version`, none when nothing is tagged)
            # and whether it is abandoned, whether its README says it was verified against
            # the real service, whether it has a docs/ folder (see config/documentation.yaml).

            YAML;
    }
}
