<?php

namespace App\Controller\Admin;

use App\Entity\Loan;
use App\Exception\BusinessRuleException;
use App\Service\LoanService;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Les prêts ne se créent/modifient pas en CRUD libre : tout passe par LoanService
 * (banque de prêt, actions Retour / Prolonger / Perdu) pour garantir les règles métier.
 */
class LoanCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly LoanService $loans,
        private readonly AdminUrlGenerator $urls,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Prêt')->setEntityLabelInPlural('Prêts')
            ->setSearchFields(['copy.barcode', 'copy.edition.work.title', 'member.cardNumber', 'member.user.lastName'])
            ->setDefaultSort(['loanedAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $open = static fn (Loan $l) => $l->isOpen();
        $return = Action::new('returnLoan', 'Retour', 'fa fa-rotate-left')->linkToCrudAction('returnLoan')
            ->renderAsForm()->displayIf($open)->askConfirmation('Enregistrer le retour du prêt %entity_id% ?');
        $renew = Action::new('renewLoan', 'Prolonger', 'fa fa-calendar-plus')->linkToCrudAction('renewLoan')
            ->renderAsForm()->displayIf($open)->askConfirmation('Prolonger le prêt %entity_id% ?');
        $lost = Action::new('lostLoan', 'Déclarer perdu', 'fa fa-circle-question')->linkToCrudAction('lostLoan')
            ->renderAsForm()->displayIf($open)
            ->askConfirmation('Déclarer perdu l\'exemplaire du prêt %entity_id% ? Le prix de remplacement sera facturé.');
        $desk = Action::new('desk', 'Nouveau prêt (banque de prêt)', 'fa fa-barcode')
            ->linkToRoute('admin_circulation')->createAsGlobalAction();

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, $desk)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $return)->add(Crud::PAGE_INDEX, $renew)
            ->add(Crud::PAGE_DETAIL, $return)->add(Crud::PAGE_DETAIL, $renew)->add(Crud::PAGE_DETAIL, $lost);
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $qb = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        $request = $this->getContext()?->getRequest();
        if ($request?->query->get('overdue')) {
            $qb->andWhere('entity.returnedAt IS NULL')->andWhere('entity.dueAt < :now')->setParameter('now', $this->clock->now());
        }

        return $qb;
    }

    #[AdminRoute(path: '/{entityId}/retour', name: 'return', options: ['methods' => ['POST']])]
    public function returnLoan(AdminContext $context): RedirectResponse
    {
        /** @var Loan $loan */
        $loan = $context->getEntity()->getInstance();

        return $this->run($loan, fn () => $this->loans->return($loan, $loan->getCopy()->getCurrentSite()), 'Retour enregistré.');
    }

    #[AdminRoute(path: '/{entityId}/prolonger', name: 'renew', options: ['methods' => ['POST']])]
    public function renewLoan(AdminContext $context): RedirectResponse
    {
        /** @var Loan $loan */
        $loan = $context->getEntity()->getInstance();

        return $this->run($loan, fn () => $this->loans->renew($loan),
            fn () => sprintf('Prêt prolongé jusqu\'au %s.', $loan->getDueAt()->format('d/m/Y')));
    }

    #[AdminRoute(path: '/{entityId}/perdu', name: 'lost', options: ['methods' => ['POST']])]
    public function lostLoan(AdminContext $context): RedirectResponse
    {
        /** @var Loan $loan */
        $loan = $context->getEntity()->getInstance();

        return $this->run($loan, fn () => $this->loans->declareLost($loan), 'Exemplaire déclaré perdu, pénalité créée.');
    }

    private function run(Loan $loan, callable $operation, string|callable $success): RedirectResponse
    {
        try {
            $operation();
            $this->addFlash('success', is_callable($success) ? $success() : $success);
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($this->urls->setController(self::class)->setAction(Action::DETAIL)->setEntityId($loan->getId())->generateUrl());
    }

    public function configureFields(string $pageName): iterable
    {
        $now = $this->clock->now();
        yield IdField::new('id');
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('site', 'Site');
        yield DateTimeField::new('loanedAt', 'Emprunté le');
        yield DateTimeField::new('dueAt', 'À rendre le');
        yield DateTimeField::new('returnedAt', 'Rendu le');
        yield IntegerField::new('renewals', 'Prolongations')->hideOnIndex();
        yield TextField::new('lateness', 'Retard')->setVirtual(true)
            ->formatValue(static function ($v, Loan $l) use ($now) {
                $d = $l->getDaysLate($now);

                return $d > 0 ? sprintf('%d j', $d) : '—';
            });
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(NullFilter::new('returnedAt', 'Statut')->setChoiceLabels('En cours', 'Rendu'))
            ->add('dueAt')->add('site')->add('member');
    }
}
