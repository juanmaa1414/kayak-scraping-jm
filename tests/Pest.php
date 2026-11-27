<?php

declare(strict_types=1);

use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

function kayakFixtureHtml(string $filename): string
{
    return (string) file_get_contents(__DIR__.'/Fixtures/kayak/'.$filename);
}
