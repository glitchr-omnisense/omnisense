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
class NewsItem extends AbstractController
{
    public function __construct(
        private readonly News $news,
    ) {
    }

    #[Route(['en' => '/news/{slug}', 'fr' => '/fr/actualites/{slug}'], name: 'app_news_item', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function __invoke(Request $request, string $slug): Response
    {
        $locale = Locale::of($request);
        $item = $this->news->get($locale, $slug) ?? throw $this->createNotFoundException(sprintf('No news "%s".', $slug));
        // Its alternates: the languages it is written in.
        $alternates = array_values(array_filter(['en', 'fr'], fn (string $l): bool => null !== $this->news->get($l, $slug)));

        return $this->render('client/news/item.html.twig', ['item' => $item, 'alternate_locales' => $alternates]);
    }
}
