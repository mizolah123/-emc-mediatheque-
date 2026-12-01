<?php

namespace App\Controller\Admin;

use App\Entity\Contribution;
use App\Enum\ContributionRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

class ContributionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Contribution::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Contribution')->setEntityLabelInPlural('Contributions')
            ->setSearchFields(['contributor.name', 'work.title'])
            ->setHelp('new', 'Renseignez soit une œuvre (auteur, scénariste, réalisateur…), soit une édition (traducteur…), pas les deux.');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('contributor', 'Contributeur')->autocomplete();
        yield EnumChoices::field('role', 'Rôle', ContributionRole::class);
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield IntegerField::new('position', 'Ordre');
    }
}
