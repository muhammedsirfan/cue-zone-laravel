<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Search\Like;

it('escapes LIKE wildcards in the term', function (): void {
    $sql = Like::apply(User::query(), ['name', 'email'], '50%_off\\')->toRawSql();

    expect($sql)->toContain("'%50\\\\%\\\\_off\\\\\\\\%'");
});
