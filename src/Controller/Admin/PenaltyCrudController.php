<?php

namespace App\Controller\Admin;

use App\Entity\Penalty;
use App\Enum\PenaltyReason;
use App\Exception\BusinessRuleException;
use App\Service\PenaltyService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;

class PenaltyCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly PenaltyService $penalties,
        private readonly AdminUrlGenerator $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Penalty::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Pénalité')->setEntityLabelInPlural('Pénalités')
            ->setSearchFields(['member.cardNumber', 'member.user.lastName', 'note'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $pay = Action::new('payPenalty', 'Encaisser', 'fa fa-cash-register')->linkToCrudAction('payPenalty')
            ->renderAsForm()->displayIf(static fn (Penalty $p) => !$p->isPaid())
            ->askConfirmation('Marquer la pénalité %entity_id% comme réglée ?');

        return $actions->disable(Action::DELETE)
            ->add(Crud::PAGE_INDEX, $pay)->add(Crud::PAGE_DETAIL, $pay)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    #[AdminRoute(path: '/{entityId}/encaisser', name: 'pay', options: ['methods' => ['POST']])]
    public function payPenalty(AdminContext $context): RedirectResponse
    {
        /** @var Penalty $p */
        $p = $context->getEntity()->getInstance();
        try {
            $this->penalties->pay($p);
            $this->addFlash('success', 'Pénalité encaissée.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($this->urls->setController(self::class)->setAction(Action::INDEX)->unset('entityId')->generateUrl());
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('member', 'Adhérent')->autocomplete();
        yield EnumChoices::field('reason', 'Motif', PenaltyReason::class);
        yield MoneyField::new('amountCents', 'Montant')->setCurrency('MAD')->setStoredAsCents();
        yield AssociationField::new('loan', 'Prêt')->hideOnIndex()->hideOnForm();
        yield TextField::new('note', 'Note');
        yield DateTimeField::new('createdAt', 'Créée le')->hideOnForm();
        yield DateTimeField::new('paidAt', 'Réglée le')->hideOnForm();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(NullFilter::new('paidAt', 'Règlement')->setChoiceLabels('Impayée', 'Réglée'))->add('member');
    }
}
