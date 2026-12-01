<?php

namespace App\Controller\Api;

use App\Catalogue\Api\ApiPages;
use App\Catalogue\Api\Directory;
use App\Catalogue\Api\Status;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The families and their APIs as cards (/apis), filtered by tags in the
 * reader's browser, and the call for maintainers and API providers
 * (/contribute) with what is wanted - both from config/apis.yaml joined to
 * the catalogue (App\Catalogue\Api\Directory).
 */
class Contribute extends AbstractController
{
    public function __construct(
        private readonly Directory $directory,
        private readonly ApiPages $pages,
    ) {
    }

    #[Route(['en' => '/contribute', 'fr' => '/fr/contribuer'], name: 'app_contribute', methods: ['GET'])]
    public function __invoke(): Response
    {
        $families = array_merge($this->directory->byStatus(Status::Wanted), $this->directory->byStatus(Status::Reserved));
        $extended = array_values(array_filter(
            $this->directory->byStatus(Status::Available),
            static fn ($family): bool => [] !== $family->getWanted(),
        ));

        return $this->render('client/apis/contribute.html.twig', [
            'directory' => $this->directory,
            'new_families' => $families,
            'extended' => $extended,
            'counts' => $this->directory->counts(),
            'templates' => ApiPages::TEMPLATES,
            'family_pages' => $this->pages->familyPages(),
        ]);
    }
}
