<?php

namespace App\Controller\Content;

use App\Content\News as NewsFeed;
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
class News extends AbstractController
{
    public function __construct(
        private readonly NewsFeed $news,
    ) {
    }

    #[Route(['en' => '/news', 'fr' => '/fr/actualites'], name: 'app_news', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        return $this->render('client/news/index.html.twig', ['items' => $this->news->all(Locale::of($request))]);
    }
}
