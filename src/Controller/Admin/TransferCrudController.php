<?php

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferStatus;
use App\Exception\BusinessRuleException;
use App\Service\CirculationService;
use Doctrine\ORM\EntityManagerInterface;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;

class TransferCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly \App\Service\Transaction $tx,
        private readonly CirculationService $circulation,
        private readonly EntityManagerInterface $em,
        private readonly AdminUrlGenerator $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Transfert')->setEntityLabelInPlural('Transferts')
            ->setSearchFields(['copy.barcode', 'copy.edition.work.title'])
            ->setDefaultSort(['sentAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $receive = Action::new('receiveTransfer', 'Réceptionner', 'fa fa-box-open')->linkToCrudAction('receiveTransfer')
            ->renderAsForm()->displayIf(static fn (Transfer $t) => $t->getStatus() === TransferStatus::InProgress);

        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, $receive)->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    #[AdminRoute(path: '/{entityId}/receptionner', name: 'receive', options: ['methods' => ['POST']])]
    public function receiveTransfer(AdminContext $context): RedirectResponse
    {
        /** @var Transfer $t */
        $t = $context->getEntity()->getInstance();
        try {
            $this->tx->run(function () use ($t): void {
                $this->circulation->receiveTransfer($t);
                $this->em->flush();
            });
            $this->addFlash('success', sprintf('Exemplaire %s réceptionné à %s.', $t->getCopy()->getBarcode(), $t->getToSite()));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($this->urls->setController(self::class)->setAction(Action::INDEX)->unset('entityId')->generateUrl());
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('fromSite', 'De');
        yield AssociationField::new('toSite', 'Vers');
        yield EnumChoices::field('status', 'Statut', TransferStatus::class);
        yield TextField::new('reason', 'Motif');
        yield AssociationField::new('reservation', 'Réservation')->hideOnIndex();
        yield DateTimeField::new('sentAt', 'Envoyé le');
        yield DateTimeField::new('receivedAt', 'Reçu le');
    }

    public function configureFilters(Filters $filters): Filters
    {
        $choices = [];
        foreach (TransferStatus::cases() as $c) {
            $choices[$c->label()] = $c->value;
        }

        return $filters->add(ChoiceFilter::new('status', 'Statut')->setChoices($choices))->add('toSite');
    }
}
