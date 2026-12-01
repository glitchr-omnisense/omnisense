<?php

namespace App\Catalogue\Api;

use App\Catalogue\Catalogue;

/**
 * What the API directory's pages share (App\Controller\Api\Index, Policies,
 * Contribute): the templates a provider starts from, the families with a
 * page of their own.
 */
class ApiPages
{
    public const TEMPLATES = ['provider' => 'provider.yml', 'company' => 'api-provider.yml'];

    public function __construct(private readonly Catalogue $catalogue)
    {
    }

    /** @return list<string> the families with a page of their own (a link to one without would be a 404) */
    public function familyPages(): array
    {
        return array_keys(array_filter($this->catalogue->families(), static fn ($f): bool => $f->hasPage()));
    }
}
