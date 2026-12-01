<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;

/**
 * Champ EasyAdmin pour un enum PHP disposant d'une méthode label().
 */
final class EnumChoices
{
    /** @param class-string<\BackedEnum> $enumClass */
    public static function field(string $property, string $label, string $enumClass): ChoiceField
    {
        $choices = [];
        foreach ($enumClass::cases() as $case) {
            $choices[$case->label()] = $case;
        }

        return ChoiceField::new($property, $label)
            ->setChoices($choices)
            ->formatValue(static fn ($value) => $value instanceof \BackedEnum && method_exists($value, 'label') ? $value->label() : $value);
    }
}
