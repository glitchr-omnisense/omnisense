<?php

namespace App\Controller\Content;

use App\Content\News;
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
class Atom extends AbstractController
{
    public function __construct(
        private readonly News $news,
    ) {
    }

    #[Route(['en' => '/news/feed.atom', 'fr' => '/fr/actualites/feed.atom'], name: 'app_news_atom', methods: ['GET'], priority: 10)]
    public function __invoke(Request $request): Response
    {
        return $this->render('client/news/feed.atom.twig', ['items' => $this->news->all(Locale::of($request))], new Response('', 200, ['Content-Type' => 'application/atom+xml; charset=UTF-8']));
    }
}
