<?php

declare(strict_types=1);

namespace App\Application\ForgetPersonalIdentifier\Component;

use App\Application\ForgetPersonalIdentifier\Data\PersonalIdentifierToForget;
use App\Application\Views\PersonalIdentifierList;
use App\Domain\FoundNumber;
use App\Domain\NotFound;
use App\Domain\NumberKind;
use App\Domain\PersonalIdentifiers;

/**
 * The owner's side forgets a number (spaces and case as bills print them ignored): a bill kept
 * personal by mistake taught it, so later bills with it would be kept personal too. The bills stay
 * where they are.
 */
final readonly class ForgetPersonally
{
    public function __construct(private PersonalIdentifiers $personal)
    {
    }

    public function __invoke(PersonalIdentifierToForget $forget): PersonalIdentifierList|NotFound
    {
        $number = FoundNumber::from(NumberKind::Customer, $forget->value);
        if ($number === null || !$this->personal->forget($number->value)) {
            return new NotFound($forget->value, 'The owner\'s own bills do not know the number');
        }

        return new PersonalIdentifierList($this->personal->all());
    }
}
