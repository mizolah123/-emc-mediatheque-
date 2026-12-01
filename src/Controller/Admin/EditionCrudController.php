<?php

namespace App\Controller\Admin;

use App\Entity\Edition;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

class EditionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Édition')->setEntityLabelInPlural('Éditions')
            ->setSearchFields(['isbn', 'publisher', 'work.title'])
            ->setDefaultSort(['id' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $import = Action::new('isbnImport', 'Créer depuis un ISBN', 'fa fa-cloud-arrow-down')
            ->linkToRoute('admin_isbn_import')->createAsGlobalAction();

        return $actions->add(Crud::PAGE_INDEX, $import)->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('coverUrl', 'Couverture')->onlyOnIndex()->setTemplatePath('admin/field/cover.html.twig');
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield TextField::new('isbn', 'ISBN');
        yield TextField::new('publisher', 'Éditeur');
        yield IntegerField::new('publishedYear', 'Année');
        yield TextField::new('language', 'Langue')->hideOnIndex();
        yield IntegerField::new('pageCount', 'Pages')->hideOnIndex();
        yield UrlField::new('coverUrl', 'URL de couverture')->hideOnIndex();
        yield MoneyField::new('replacementPriceCents', 'Prix de remplacement')->setCurrency('MAD')->setStoredAsCents()->hideOnIndex();
        yield AssociationField::new('copies', 'Exemplaires')->hideOnForm();
        yield AssociationField::new('contributions', 'Contributions (édition)')->onlyOnDetail()
            ->setTemplatePath('admin/field/list.html.twig');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('publisher')->add('publishedYear');
    }
}
