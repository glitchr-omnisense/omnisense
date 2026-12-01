<?php

namespace App\Controller\Main;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The site's own pages: the home page (Omni and its turning suffix, the
 * foundation - the core, the families, the bridges - and apart, optional,
 * the prepared structures), how to support the project, the legal pages
 * and the page for unknown addresses. Every route is localized: English at
 * the root, French under /fr.
 */
class Privacy extends AbstractController
{
    #[Route(['en' => '/privacy', 'fr' => '/fr/confidentialite'], name: 'app_privacy', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('client/pages/privacy.html.twig');
    }
}
