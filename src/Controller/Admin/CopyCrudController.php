<?php

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Enum\CopyStatus;
use App\Exception\BusinessRuleException;
use App\Service\LoanService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;

class CopyCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly LoanService $loans,
        private readonly AdminUrlGenerator $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Exemplaire')->setEntityLabelInPlural('Exemplaires')
            ->setSearchFields(['barcode', 'edition.isbn', 'edition.work.title'])
            ->setDefaultSort(['barcode' => 'ASC'])
            ->setHelp('edit', 'L\'état d\'un exemplaire évolue uniquement via les opérations de circulation (prêt, retour, réservation, transfert).');
    }

    public function configureActions(Actions $actions): Actions
    {
        $damaged = Action::new('markDamaged', 'Signaler abîmé', 'fa fa-triangle-exclamation')
            ->linkToCrudAction('markDamaged')->renderAsForm()
            ->askConfirmation('Retirer l\'exemplaire %entity_id% de la circulation (abîmé) ?')
            ->displayIf(static fn (Copy $c) => $c->getStatus() === CopyStatus::Available);

        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_DETAIL, $damaged);
    }

    #[AdminRoute(path: '/{entityId}/abime', name: 'mark_damaged', options: ['methods' => ['POST']])]
    public function markDamaged(AdminContext $context): RedirectResponse
    {
        /** @var Copy $copy */
        $copy = $context->getEntity()->getInstance();
        try {
            $this->loans->markDamaged($copy, 'Signalé abîmé par '.$this->getUser()?->getUserIdentifier());
            $this->addFlash('success', 'Exemplaire retiré de la circulation.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($this->urls->setController(self::class)->setAction(Action::DETAIL)->setEntityId($copy->getId())->generateUrl());
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('barcode', 'Code-barres');
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('homeSite', 'Site propriétaire');
        yield AssociationField::new('currentSite', 'Site actuel')->hideOnForm();
        yield EnumChoices::field('status', 'État', CopyStatus::class)->hideOnForm();
        yield DateField::new('acquiredAt', 'Acquis le')->hideOnIndex();
        yield TextField::new('note', 'Note')->hideOnIndex();
    }

    public function configureFilters(Filters $filters): Filters
    {
        $choices = [];
        foreach (CopyStatus::cases() as $c) {
            $choices[$c->label()] = $c->value;
        }

        return $filters->add(ChoiceFilter::new('status', 'État')->setChoices($choices))
            ->add('homeSite')->add('currentSite');
    }
}
