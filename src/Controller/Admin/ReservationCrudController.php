<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Service\ReservationService;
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
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;

class ReservationCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly AdminUrlGenerator $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Réservation')->setEntityLabelInPlural('Réservations')
            ->setSearchFields(['edition.work.title', 'member.cardNumber', 'member.user.lastName'])
            ->setDefaultSort(['createdAt' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $cancel = Action::new('cancelReservation', 'Annuler', 'fa fa-ban')->linkToCrudAction('cancelReservation')
            ->renderAsForm()->displayIf(static fn (Reservation $r) => $r->isActive())
            ->askConfirmation('Annuler la réservation %entity_id% ?');
        $expire = Action::new('expireHolds', 'Expirer les mises de côté échues', 'fa fa-hourglass-end')
            ->linkToCrudAction('expireHolds')->renderAsForm()->createAsGlobalAction();

        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $cancel)->add(Crud::PAGE_DETAIL, $cancel)
            ->add(Crud::PAGE_INDEX, $expire);
    }

    #[AdminRoute(path: '/{entityId}/annuler', name: 'cancel', options: ['methods' => ['POST']])]
    public function cancelReservation(AdminContext $context): RedirectResponse
    {
        /** @var Reservation $r */
        $r = $context->getEntity()->getInstance();
        try {
            $this->reservations->cancel($r);
            $this->addFlash('success', 'Réservation annulée.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($this->urls->setController(self::class)->setAction(Action::INDEX)->unset('entityId')->generateUrl());
    }

    #[AdminRoute(path: '/expirer', name: 'expire', options: ['methods' => ['POST']])]
    public function expireHolds(): RedirectResponse
    {
        $n = $this->reservations->expireOverdueHolds();
        $this->addFlash('info', sprintf('%d mise(s) de côté expirée(s).', $n));

        return $this->redirect($this->urls->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('edition', 'Document');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('pickupSite', 'Site de retrait');
        yield EnumChoices::field('status', 'Statut', ReservationStatus::class);
        yield DateTimeField::new('createdAt', 'Demandée le');
        yield AssociationField::new('assignedCopy', 'Exemplaire attribué')->hideOnIndex();
        yield DateTimeField::new('readyAt', 'Mise de côté le')->hideOnIndex();
        yield DateTimeField::new('expiresAt', 'À retirer avant');
        yield DateTimeField::new('closedAt', 'Clôturée le')->hideOnIndex();
    }

    public function configureFilters(Filters $filters): Filters
    {
        $choices = [];
        foreach (ReservationStatus::cases() as $c) {
            $choices[$c->label()] = $c->value;
        }

        return $filters->add(ChoiceFilter::new('status', 'Statut')->setChoices($choices))->add('pickupSite');
    }
}
