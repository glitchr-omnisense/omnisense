<?php

namespace App\Controller\Catalogue;

use App\Catalogue\Catalogue;
use App\Catalogue\Package as PackageEntry;
use App\Content\Documentation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** A package: its manual when it has one (the header there says what this page said); else what the catalogue knows. */
class Package extends AbstractController
{
    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly Documentation $documentation,
    ) {
    }

    #[Route(['en' => '/packages/{vendor}/{name}', 'fr' => '/fr/paquets/{vendor}/{name}'], name: 'app_package', requirements: ['vendor' => '[a-z0-9][a-z0-9_.-]*', 'name' => '[a-z0-9][a-z0-9_.-]*'], methods: ['GET'])]
    public function __invoke(string $vendor, string $name): Response
    {
        // A JavaScript library (@glitchr/flowjs) is at /packages/glitchr/flowjs.
        $package = $this->catalogue->find($vendor.'/'.$name) ?? $this->catalogue->find('@'.$vendor.'/'.$name);
        if (null === $package) {
            // A package's former name (omnibase/blog, now omnipack/blog): to the manual of the package it now is.
            $manual = $this->documentation->renamed(PackageEntry::keyOf($vendor.'/'.$name)) ?? throw $this->createNotFoundException(sprintf('No package "%s/%s".', $vendor, $name));

            return $this->redirectToRoute('app_manual', ['key' => $manual->key, 'series' => $manual->default], Response::HTTP_MOVED_PERMANENTLY);
        }
        $manual = $this->documentation->manualOf($package->getName());
        if (null !== $manual) {
            return $this->redirectToRoute('app_manual', ['key' => $manual->key, 'series' => $manual->default], Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->render('client/catalogue/package.html.twig', [
            'package' => $package,
            'family' => null !== $package->getFamily() ? $this->catalogue->family($package->getFamily()) : null,
            'manual' => null,
            'tree' => [],
            'requires' => array_values(array_filter(array_map($this->catalogue->find(...), $package->getRequires()))),
            'required_by' => $this->catalogue->requiredBy($package),
        ]);
    }
}
