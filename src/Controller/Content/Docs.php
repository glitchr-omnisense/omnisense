<?php

namespace App\Controller\Content;

use App\Catalogue\Catalogue;
use App\Content\Documentation;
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
class Docs extends AbstractController
{
    public function __construct(
        private readonly Guides $guides,
    ) {
    }

    #[Route(['en' => '/docs', 'fr' => '/fr/docs'], name: 'app_docs', methods: ['GET'])]
    public function __invoke(Request $request, Documentation $documentation, Catalogue $catalogue): Response
    {
        return $this->render('client/docs/index.html.twig', [
            'guides' => $this->guides->all(Locale::of($request)),
            'manuals' => $documentation->manuals(),
            'catalogue' => $catalogue,
            'documentation' => $documentation,
        ]);
    }
}
