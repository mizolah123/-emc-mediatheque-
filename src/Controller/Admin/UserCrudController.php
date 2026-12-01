<?php

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Gestion des comptes (personnel surtout). Réservé aux administrateurs.
 */
class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Compte')->setEntityLabelInPlural('Comptes')
            ->setSearchFields(['email', 'lastName', 'firstName'])
            ->setHelp('index', 'Les comptes adhérents se créent depuis le menu Adhérents.');
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withPassword(parent::createNewFormBuilder($entityDto, $formOptions, $context), true);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withPassword(parent::createEditFormBuilder($entityDto, $formOptions, $context), false);
    }

    private function withPassword(FormBuilderInterface $builder, bool $required): FormBuilderInterface
    {
        $builder->add('plainPassword', PasswordType::class, [
            'label' => 'Mot de passe', 'mapped' => false, 'required' => $required,
            'help' => $required ? null : 'Laisser vide pour ne pas changer.',
        ]);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $plain = $event->getForm()->get('plainPassword')->getData();
            if ($plain) {
                /** @var User $user */
                $user = $event->getData();
                $user->setPassword($this->hasher->hashPassword($user, $plain));
            }
        });

        return $builder;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield EmailField::new('email', 'Email');
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield ChoiceField::new('roles', 'Rôles')->allowMultipleChoices()->renderExpanded()
            ->setChoices(['Adhérent' => User::ROLE_MEMBER, 'Bibliothécaire' => User::ROLE_LIBRARIAN, 'Administrateur' => User::ROLE_ADMIN]);
    }
}
