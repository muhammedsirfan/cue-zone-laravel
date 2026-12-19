<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Someone a source can hold personal data about.
 *
 * Sources type against this rather than `User` so that a project adding a
 * separate customers table does not have to rewrite the registry: customers are
 * a different table with a different lawful basis, not a kind of staff account.
 */
interface PersonalDataSubject
{
    /** @return mixed The primary key sources scope their queries by. */
    public function getKey();
}
