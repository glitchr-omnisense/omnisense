<?php

namespace App\Controller\Documentation;

use App\Content\Documentation;
use App\Content\ManualPages;
use App\Site\Locale;
use Omnidocs\OnePage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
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
class Api extends AbstractController
{
    public function __construct(
        private readonly Documentation $documentation,
        private readonly ManualPages $pages,
    ) {
    }

    #[Route(['en' => '/docs/{key}/{series}/api', 'fr' => '/fr/docs/{key}/{series}/api'], name: 'app_manual_api', requirements: ['key' => ManualPages::KEY, 'series' => ManualPages::SERIES], methods: ['GET'], priority: 5)]
    public function __invoke(Request $request, string $key, string $series): Response
    {
        // A former key (a renamed package) or a former series name: the address it now is.
        $renamed = $this->pages->manual($key);
        if ($renamed->key !== $key || null !== $renamed->renamed($series)) {
            return $this->redirectToRoute('app_manual_api', ['key' => $renamed->key, 'series' => $renamed->renamed($series) ?? $series, '_locale' => Locale::of($request)], Response::HTTP_MOVED_PERMANENTLY);
        }
        $manual = $this->pages->series($key, $series);
        $version = $this->documentation->api($manual, $series) ?? throw $this->createNotFoundException(sprintf('%s %s has no API reference.', $key, $series));
        $locale = Locale::of($request);
        $url = $this->generateUrl('app_manual_api', ['key' => $key, 'series' => $series, '_locale' => $locale]);

        return $this->render('client/docs/manual.html.twig', $this->pages->onePage($manual, $series, new OnePage($version, $this->documentation->linker($manual, $series, $url), $url), $locale, true));
    }
}
