<?php

namespace App\Controller\Documentation;

use App\Content\Documentation;
use App\Content\ManualPages;
use App\Site\Locale;
use Omnibridge\Static\StaticResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** A page's former address: its part of the one page, the visitor's #anchor carried over (prefixed as the part's are). */
class Page extends AbstractController
{
    public function __construct(
        private readonly Documentation $documentation,
        private readonly ManualPages $pages,
    ) {
    }

    #[Route(['en' => '/docs/{key}/{series}/{path}', 'fr' => '/fr/docs/{key}/{series}/{path}'], name: 'app_manual_page', requirements: ['key' => ManualPages::KEY, 'series' => ManualPages::SERIES, 'path' => '[a-z0-9][a-z0-9/-]*'], methods: ['GET'])]
    public function __invoke(Request $request, string $key, string $series, string $path): Response
    {
        // A page under a former key (a renamed package) or of a renamed series: straight to its part where it now is.
        $renamed = $this->pages->manual($key);
        if ($renamed->key !== $key || null !== $renamed->renamed($series)) {
            return $this->__invoke($request, $renamed->key, $renamed->renamed($series) ?? $series, $path);
        }
        $manual = $this->pages->series($key, $series);
        if (!\in_array($path, $this->documentation->formerAddresses($manual, $series), true)) {
            throw $this->createNotFoundException(sprintf('%s %s has no page "%s".', $key, $series, $path));
        }
        $url = $this->generateUrl('app_manual', ['key' => $key, 'series' => $series, '_locale' => Locale::of($request)]);
        $one = $this->documentation->onePage($manual, $series, $url);
        $redirect = $one?->redirects()[$path] ?? throw $this->createNotFoundException();

        return new RedirectResponse($url.'#'.$redirect['anchor'], Response::HTTP_MOVED_PERMANENTLY, [StaticResponse::FRAGMENT_HEADER => $redirect['prefix']]);
    }
}
