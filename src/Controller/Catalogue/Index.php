<?php

namespace App\Controller\Catalogue;

use App\Catalogue\Catalogue;
use App\Catalogue\PackageSearch;
use App\Catalogue\Tier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The catalogue, read from catalog/*.yaml: every package in one list that
 * the page's script narrows as one types (a family and a kind to narrow it
 * further, kept in the address's fragment - a static page has no query); a
 * page per family; a page per package.
 */
class Index extends AbstractController
{
    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly PackageSearch $search,
    ) {
    }

    #[Route(['en' => '/packages', 'fr' => '/fr/paquets'], name: 'app_packages', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('client/catalogue/index.html.twig', [
            'rows' => $this->search->all(),
            'families' => $this->catalogue->families(),
            'family_pages' => array_keys(array_filter($this->catalogue->families(), static fn ($f): bool => $f->hasPage())),
            'kinds' => array_map(static fn (Tier $t): string => $t->kind(), PackageSearch::ORDER),
            'counts' => $this->catalogue->counts(),
        ]);
    }
}
