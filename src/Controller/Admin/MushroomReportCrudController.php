<?php

namespace App\Controller\Admin;

use App\Entity\MushroomReport;
use App\Enum\ReportStatus;
use App\Enum\ReportType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Hlásenia problémov s hríbikmi. Vznikajú len z webu/appky (MushroomReportService) — ručne sa nepridávajú,
 * admin mení stav (nové → vyriešené / zamietnuté) a môže si pripísať poznámku.
 */
class MushroomReportCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return MushroomReport::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Hlásenie')
            ->setEntityLabelInPlural('Hlásenia')
            ->setDefaultSort(['status' => 'ASC', 'createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::NEW);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Stav')->setChoices($this->statusChoices()))
            ->add(ChoiceFilter::new('type', 'Typ')->setChoices($this->typeChoices()));
    }

    public function configureFields(string $pageName): iterable
    {
        $mushroomLink = fn ($mushroom) => $mushroom ? sprintf(
            '<a href="%s" target="_blank">%s</a> <span class="text-muted">#%d</span>',
            htmlspecialchars($this->urlGenerator->generate('mushroom_detail', ['id' => $mushroom->getId()])),
            htmlspecialchars((string) $mushroom->getTitle()),
            $mushroom->getId(),
        ) : '';

        return [
            IdField::new('id')->onlyOnIndex(),
            ChoiceField::new('status', 'Stav')
                ->setChoices($this->statusChoices())
                ->renderAsBadges([
                    ReportStatus::New->value => 'warning',
                    ReportStatus::Resolved->value => 'success',
                    ReportStatus::Rejected->value => 'secondary',
                ]),
            ChoiceField::new('type', 'Typ')->setChoices($this->typeChoices())->setDisabled(),
            TextField::new('mushroom', 'Hríbik')->formatValue(fn ($v, MushroomReport $r) => $mushroomLink($r->getMushroom()))
                ->renderAsHtml()->hideOnForm(),
            TextField::new('duplicateOf', 'Pôvodný hríbik')->formatValue(fn ($v, MushroomReport $r) => $mushroomLink($r->getDuplicateOf()))
                ->renderAsHtml()->hideOnForm(),
            TextareaField::new('text', 'Text')->setDisabled()
                ->formatValue(fn ($value) => mb_strlen($value ?? '') > 80 && $pageName === Crud::PAGE_INDEX ? mb_substr($value, 0, 80) . '…' : $value),
            EmailField::new('email', 'E-mail')->setDisabled(),
            TextareaField::new('adminNote', 'Poznámka admina')->hideOnIndex(),
            TextField::new('source', 'Zdroj')->setDisabled()->hideOnIndex(),
            DateTimeField::new('createdAt', 'Nahlásené')->hideOnForm(),
            DateTimeField::new('resolvedAt', 'Spracované')->hideOnForm()->hideOnIndex(),
        ];
    }

    /** @return array<string, ReportStatus> */
    private function statusChoices(): array
    {
        $choices = [];
        foreach (ReportStatus::cases() as $status) {
            $choices[$status->label()] = $status;
        }

        return $choices;
    }

    /** @return array<string, ReportType> */
    private function typeChoices(): array
    {
        $choices = [];
        foreach (ReportType::cases() as $type) {
            $choices[$this->translator->trans($type->labelKey(), [], 'messages', 'sk')] = $type;
        }

        return $choices;
    }
}
