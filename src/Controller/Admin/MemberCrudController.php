<?php

namespace App\Controller\Admin;

use App\Entity\Member;
use App\Entity\User;
use App\Form\UserAccountType;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class MemberCrudController extends AbstractCrudController
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Member::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Adhérent')->setEntityLabelInPlural('Adhérents')
            ->setSearchFields(['cardNumber', 'user.lastName', 'user.firstName', 'user.email', 'phone'])
            ->setDefaultSort(['cardNumber' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $desk = Action::new('desk', 'Banque de prêt', 'fa fa-barcode')
            ->linkToUrl(fn (Member $m) => $this->generateUrl('admin_circulation', ['card' => $m->getCardNumber()]));

        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)->add(Crud::PAGE_INDEX, $desk)->add(Crud::PAGE_DETAIL, $desk);
    }

    public function createEntity(string $entityFqcn): Member
    {
        $user = (new User())->setRoles([User::ROLE_MEMBER]);

        return (new Member())->setUser($user);
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withAccountForm(parent::createNewFormBuilder($entityDto, $formOptions, $context), true);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withAccountForm(parent::createEditFormBuilder($entityDto, $formOptions, $context), false);
    }

    private function withAccountForm(FormBuilderInterface $builder, bool $isNew): FormBuilderInterface
    {
        $builder->add('user', UserAccountType::class, ['label' => 'Compte', 'require_password' => $isNew]);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $plain = $event->getForm()->get('user')->get('plainPassword')->getData();
            /** @var Member $member */
            $member = $event->getData();
            if ($plain) {
                $member->getUser()->setPassword($this->hasher->hashPassword($member->getUser(), $plain));
            }
        });

        return $builder;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('cardNumber', 'N° de carte');
        yield TextField::new('fullName', 'Nom')->hideOnForm();
        yield TextField::new('user.email', 'Email')->hideOnForm();
        yield AssociationField::new('plan', 'Formule');
        yield AssociationField::new('homeSite', 'Site de rattachement');
        yield DateField::new('subscriptionEndsAt', 'Fin d\'abonnement');
        yield TextField::new('phone', 'Téléphone')->hideOnIndex();
        yield DateField::new('createdAt', 'Inscrit le')->hideOnForm()->hideOnIndex();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('plan')->add('homeSite')->add('subscriptionEndsAt');
    }
}
