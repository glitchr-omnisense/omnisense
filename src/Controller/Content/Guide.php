<?php

namespace App\Controller\Content;

use App\Catalogue\Catalogue;
use App\Content\Guides;
use App\Site\Locale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The written pages: the documentation's entry (the guides, then a manual
 * per package), each guide (docs/<locale>/*.md) and the news
 * (news/*.<locale>.md) with their Atom and RSS feeds.
 */
class Guide extends AbstractController
{
    public function __construct(
        private readonly Guides $guides,
    ) {
    }

    #[Route(['en' => '/guides/{slug}', 'fr' => '/fr/guides/{slug}'], name: 'app_guide', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function __invoke(Request $request, string $slug, Catalogue $catalogue): Response
    {
        $locale = Locale::of($request);
        $guide = $this->guides->get($locale, $slug) ?? throw $this->createNotFoundException(sprintf('No guide "%s".', $slug));

        return $this->render('client/docs/guide.html.twig', [
            'guide' => $guide,
            'guides' => $this->guides->all($locale),
            // The Install guide ends on the releases of each family, read from the catalogue.
            'catalogue' => $catalogue,
        ]);
    }
}
