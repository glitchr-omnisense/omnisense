<?php

namespace App\Controller\Documentation;

use App\Content\ManualPages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Each package's documentation, one page per package and series:
 * /docs/<key>/<series> holds the whole of its docs/ folder - the home, then
 * every page in reading order (omnidocs' OnePage) - read from its own
 * repository at the commit config/documentation.yaml pins, beside a sidebar
 * whose table of contents sticks and follows the reading; its header says
 * what the catalogue knew of the package (CI, live check, version,
 * repository), a family's core lists its providers. /docs/<key>/<series>/api
 * is a PHP package's API reference, read from its sources.
 *
 * The former address of each page, /docs/<key>/<series>/<page>, redirects
 * to its part of the one page, the visitor's #anchor carried over. /docs/<key>
 * and /docs/<key>/latest redirect to the default series. An older series is
 * published with a notice, out of search engines' indexes. A series' former
 * name (`formerly`) redirects each of its addresses to the series it now is,
 * a renamed package's former key (omnibase-blog) each of its own to its new one.
 */
class Root extends AbstractController
{
    public function __construct(
        private readonly ManualPages $pages,
    ) {
    }

    #[Route(['en' => '/docs/{key}', 'fr' => '/fr/docs/{key}'], name: 'app_manual_root', requirements: ['key' => ManualPages::KEY], methods: ['GET'])]
    public function __invoke(string $key): Response
    {
        $manual = $this->pages->manual($key);

        return $this->redirectToRoute('app_manual', ['key' => $manual->key, 'series' => $manual->default], Response::HTTP_MOVED_PERMANENTLY);
    }
}
