<?php

namespace App\Controller\Main;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The page a static host serves for an unknown address (404.html in the export), in English: its
 * route has no language of its own, and the build renders it after pages of both.
 */
class NotFound extends AbstractController
{
    #[Route('/not-found', name: 'app_not_found', defaults: ['_locale' => 'en'], methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('client/pages/not_found.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
    }
}
