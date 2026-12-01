<?php

namespace App\Controller\Admin;

use App\Entity\Work;
use App\Enum\DocumentType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

class WorkCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Œuvre')->setEntityLabelInPlural('Œuvres')
            ->setSearchFields(['title', 'contributions.contributor.name', 'editions.isbn'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('title', 'Titre');
        yield EnumChoices::field('type', 'Type', DocumentType::class);
        yield TextField::new('creatorsLabel', 'Auteurs / créateurs')->hideOnForm();
        yield IntegerField::new('firstPublishedYear', 'Année de 1re parution')->setRequired(false);
        yield TextareaField::new('summary', 'Résumé')->hideOnIndex();
        yield AssociationField::new('editions', 'Éditions')->hideOnForm();
        yield AssociationField::new('contributions', 'Contributions')->onlyOnDetail()
            ->setTemplatePath('admin/field/list.html.twig');
    }

    public function configureFilters(Filters $filters): Filters
    {
        $choices = [];
        foreach (DocumentType::cases() as $c) {
            $choices[$c->label()] = $c->value;
        }

        return $filters->add(ChoiceFilter::new('type', 'Type')->setChoices($choices));
    }
}
