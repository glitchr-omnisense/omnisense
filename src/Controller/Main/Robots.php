<?php

namespace App\Controller\Main;

use App\Site\Identity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** robots.txt, with the sitemap the static export writes beside it. */
class Robots extends AbstractController
{
    #[Route('/robots.txt', name: 'app_robots', defaults: ['_locale' => 'en'], methods: ['GET'])]
    public function __invoke(Identity $site): Response
    {
        return new Response("User-agent: *\nAllow: /\n\nSitemap: ".$site->absolute('/sitemap.xml')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
