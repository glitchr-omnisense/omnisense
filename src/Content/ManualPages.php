<?php

namespace App\Content;

use App\Catalogue\Catalogue;
use App\Catalogue\Compatibility;
use Omnidocs\OnePage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What a package's documentation pages share (App\Controller\Documentation\*):
 * the shapes of their addresses, the manual and the series they name - not
 * found otherwise -, and what the one page of a series shows.
 */
class ManualPages
{
    public const KEY = '[a-z0-9][a-z0-9-]*';
    public const SERIES = '[0-9a-z][a-z0-9.-]*';

    public function __construct(
        private readonly Documentation $documentation,
        private readonly Catalogue $catalogue,
        private readonly Compatibility $compatibility,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /** The manual at a key, or the one a former key now is (Documentation::renamed(): its addresses redirect). */
    public function manual(string $key): Manual
    {
        return $this->documentation->manual($key) ?? $this->documentation->renamed($key) ?? throw new NotFoundHttpException(sprintf('No manual "%s".', $key));
    }

    public function series(string $key, string $series): Manual
    {
        $manual = $this->manual($key);
        if (!$manual->has($series)) {
            throw new NotFoundHttpException(sprintf('%s has no series "%s".', $key, $series));
        }

        return $manual;
    }

    /** @return array<string, mixed> client/docs/manual.html.twig's parameters */
    public function onePage(Manual $manual, string $series, ?OnePage $one, string $locale, bool $api): array
    {
        $package = $this->catalogue->find($manual->package);
        $family = null !== $package && null !== $package->getFamily() ? $this->catalogue->family($package->getFamily()) : null;
        // The version selector: the same page in each series.
        $versions = [];
        foreach ($manual->series() as $other) {
            $versions[$other] = $this->urls->generate($api && null !== $this->documentation->api($manual, $other) ? 'app_manual_api' : 'app_manual', ['key' => $manual->key, 'series' => $other, '_locale' => $locale]);
        }
        // A family's own package lists the family's other packages, each straight to its manual.
        $members = null !== $family && $family->getOwn() === $package ? $family->getMembers() : [];

        return [
            'manual' => $manual,
            'series' => $series,
            'versions' => $versions,
            'canonical' => $manual->isCurrent($series),
            'source' => $manual->versions[$series],
            'commit' => $this->documentation->commit($manual, $series),
            'package' => $package,
            'family' => $family,
            'members' => $members,
            'requires' => null !== $package ? array_values(array_filter(array_map($this->catalogue->find(...), $package->getRequires()))) : [],
            'compat' => null !== $package ? $this->compatibility->of($package) : null,
            'one' => $one,
            'api' => $api,
            'has_api' => null !== $this->documentation->api($manual, $series),
        ];
    }
}
