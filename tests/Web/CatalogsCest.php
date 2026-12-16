<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class CatalogsCest
{
    public function includeSelectsCatalogs(WebTester $I): void
    {
        $I->amOnPage('/api/v1/catalogs?include=eventFormats,organizers,eventFormats');
        $I->canSeeResponseCodeIs(200);
        $I->seeInSource('"eventFormats":[{"id":"online","label":"Онлайн"}');
        $I->seeInSource('"organizers":[{"id":"sitc","label":"SITC"}');
        $I->dontSeeInSource('"eventTypes"');
    }

    public function invalidIncludeReturnsFieldError(WebTester $I): void
    {
        $I->amOnPage('/api/v1/catalogs?include=eventFormats,unknown');
        $I->canSeeResponseCodeIs(422);
        $I->seeInSource('"fields":{"include":');

        $I->amOnPage('/api/v1/catalogs?include[]=eventFormats');
        $I->canSeeResponseCodeIs(422);
        $I->seeInSource('"fields":{"include":');
    }
}
