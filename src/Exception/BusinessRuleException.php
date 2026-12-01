<?php

namespace App\Exception;

/**
 * Violation d'une règle métier. Le message est destiné à l'utilisateur final.
 */
class BusinessRuleException extends \DomainException
{
}
