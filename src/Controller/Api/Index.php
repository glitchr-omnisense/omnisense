<?php

namespace App\Controller\Api;

use App\Catalogue\Api\ApiPages;
use App\Catalogue\Api\Directory;
use App\Catalogue\Api\Policy;
use App\Catalogue\Api\Status;
use App\Site\Locale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The families and their APIs as cards (/apis), filtered by tags in the
 * reader's browser, and the call for maintainers and API providers
 * (/contribute) with what is wanted - both from config/apis.yaml joined to
 * the catalogue (App\Catalogue\Api\Directory).
 */
class Index extends AbstractController
{
    public function __construct(
        private readonly Directory $directory,
        private readonly ApiPages $pages,
    ) {
    }

    #[Route(['en' => '/apis', 'fr' => '/fr/api'], name: 'app_apis', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $families = $this->directory->families();

        return $this->render('client/apis/index.html.twig', [
            'directory' => $this->directory,
            'families' => $families,
            'providers' => $this->directory->providers(),
            'capabilities' => $this->directory->capabilities(Locale::of($request)),
            'statuses' => array_map(static fn (Status $s): string => $s->value, Status::cases()),
            'auths' => [...Policy::ACCESS, 'undeclared'],
            'commercials' => [...Policy::PERMISSIONS, 'undeclared'],
            'counts' => $this->directory->counts(),
            'templates' => ApiPages::TEMPLATES,
            'family_pages' => $this->pages->familyPages(),
        ]);
    }
}
