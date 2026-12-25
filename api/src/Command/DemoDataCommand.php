<?php

namespace App\Command;

use App\Entity\Activity;
use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\Deal;
use App\Entity\LeadForm;
use App\Entity\Stage;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fills the first tenant with invented sample data, so a fresh
 * installation can be explored without typing records by hand.
 *
 * All names are made up, mail addresses use example.com and the phone
 * numbers come from the range reserved for fiction.
 */
#[AsCommand(
    name: 'app:demo:laden',
    description: 'Lädt erfundene Beispieldaten in den ersten Mandanten.',
)]
final class DemoDataCommand extends Command
{
    /** name, city */
    private const COMPANIES = [
        ['Musterbau Nord GmbH', 'Hamburg'],
        ['Beispiel Solar AG', 'Freiburg'],
        ['Fantasie Logistik KG', 'Leipzig'],
        ['Probehaus Immobilien', 'Köln'],
        ['Testfeld Agrar eG', 'Münster'],
    ];

    /** first name, last name, position, company index, status, source, consent given */
    private const CONTACTS = [
        ['Marion', 'Beispiel', 'Geschäftsführung', 0, 'kunde', 'messe', true],
        ['Jonas', 'Probst', 'Einkauf', 0, 'kunde', 'empfehlung', true],
        ['Aylin', 'Muster', 'Projektleitung', 1, 'qualifiziert', 'formular', true],
        ['Peter', 'Versuch', 'Technik', 1, 'in_kontakt', 'telefon', false],
        ['Sofia', 'Exempel', 'Disposition', 2, 'qualifiziert', 'eigene_recherche', true],
        ['David', 'Platzhalter', 'Betriebsleitung', 2, 'neu', 'formular', true],
        ['Lena', 'Vorlage', 'Vertrieb', 3, 'in_kontakt', 'messe', false],
        ['Emre', 'Schablone', 'Verwaltung', 3, 'kein_interesse', 'telefon', false],
        ['Clara', 'Fiktiv', 'Vorstand', 4, 'neu', 'formular', true],
        ['Noah', 'Erdacht', 'Einkauf', 4, 'in_kontakt', 'sonstiges', false],
    ];

    /** title, value in EUR, stage index, contact index, days until expected close */
    private const DEALS = [
        ['Hallenanbau Planung', '48000.00', 0, 0, 40],
        ['Wartungsvertrag 2 Jahre', '12500.00', 1, 1, 21],
        ['Solardach Lager', '86000.00', 1, 2, 35],
        ['Flottenumstellung', '132000.00', 2, 4, 60],
        ['Standortberatung', '7400.00', 2, 6, 14],
        ['Bewässerungsanlage', '23900.00', 3, 8, 10],
        ['Büroumbau', '31000.00', 4, 3, -12],
        ['Messestand', '5600.00', 5, 7, -30],
    ];

    /** type, subject, contact index, days until due, done */
    private const ACTIVITIES = [
        ['anruf', 'Rückruf wegen Angebot', 2, 0, false],
        ['aufgabe', 'Angebot nachfassen', 4, -2, false],
        ['termin', 'Vor-Ort-Termin Halle', 0, 3, false],
        ['email', 'Unterlagen verschickt', 1, -5, true],
        ['notiz', 'Interesse an Speicherlösung', 3, -1, true],
        ['aufgabe', 'Referenzen zusammenstellen', 6, 5, false],
    ];

    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $tenant = $this->em->getRepository(Tenant::class)->findOneBy([], ['id' => 'ASC']);
        if ($tenant === null) {
            $io->error('Noch kein Mandant vorhanden. Zuerst app:setup ausführen.');

            return Command::FAILURE;
        }

        // Never mix invented records into a tenant that is already in use.
        if ($this->em->getRepository(Contact::class)->count(['tenant' => $tenant]) > 0) {
            $io->writeln('Der Mandant hat schon Kontakte, keine Beispieldaten geladen.');

            return Command::SUCCESS;
        }

        $owner = $this->em->getRepository(User::class)->findOneBy(['tenant' => $tenant]);
        $stages = $this->em->getRepository(Stage::class)->findBy(['tenant' => $tenant], ['position' => 'ASC']);
        if ($stages === []) {
            $io->error('Der Mandant hat keine Pipeline-Phasen.');

            return Command::FAILURE;
        }

        $companies = [];
        foreach (self::COMPANIES as [$name, $city]) {
            $company = (new Company())->setName($name)->setCity($city)->setTenant($tenant);
            $this->em->persist($company);
            $companies[] = $company;
        }

        $contacts = [];
        foreach (self::CONTACTS as $i => [$first, $last, $position, $companyIndex, $status, $source, $consent]) {
            $contact = (new Contact())
                ->setFirstName($first)
                ->setLastName($last)
                ->setEmail(strtolower($first . '.' . $last) . '@example.com')
                ->setPhone(sprintf('030 23125 %03d', 100 + $i))
                ->setPosition($position)
                ->setCompany($companies[$companyIndex])
                ->setPrimaryContact($i % 2 === 0)
                ->setStatus($status)
                ->setSource($source)
                ->setDeleteAfter(new \DateTimeImmutable('+1 year'))
                ->setTenant($tenant);
            if ($consent) {
                $contact
                    ->setConsentGivenAt(new \DateTimeImmutable(sprintf('-%d days', 10 + $i)))
                    ->setConsentText('Ich möchte Informationen zu Angeboten erhalten.');
            }
            $this->em->persist($contact);
            $contacts[] = $contact;
        }

        foreach (self::DEALS as $i => [$title, $value, $stageIndex, $contactIndex, $days]) {
            $stage = $stages[min($stageIndex, count($stages) - 1)];
            $deal = (new Deal())
                ->setTitle($title)
                ->setValue($value)
                ->setStage($stage)
                ->setPosition($i)
                ->setContact($contacts[$contactIndex])
                ->setCompany($contacts[$contactIndex]->getCompany())
                ->setOwner($owner)
                ->setExpectedCloseAt(new \DateTimeImmutable(sprintf('%+d days', $days)))
                ->setTenant($tenant);
            if ($stage->getArt() === Stage::VERLOREN) {
                $deal->setLostReason('Budget verschoben');
            }
            $this->em->persist($deal);
        }

        foreach (self::ACTIVITIES as [$type, $subject, $contactIndex, $days, $done]) {
            $activity = (new Activity())
                ->setType($type)
                ->setSubject($subject)
                ->setContact($contacts[$contactIndex])
                ->setAssignedTo($owner)
                ->setDueAt(new \DateTimeImmutable(sprintf('%+d days', $days)))
                ->setDone($done)
                ->setTenant($tenant);
            $this->em->persist($activity);
        }

        $form = (new LeadForm())
            ->setName('Kontaktformular Website')
            ->setConsentText('Ich bin einverstanden, dass meine Angaben zur Beantwortung gespeichert werden.')
            ->setTenant($tenant);
        $this->em->persist($form);

        $this->em->flush();

        $io->success(sprintf(
            'Beispieldaten geladen: %d Firmen, %d Kontakte, %d Vorgänge, %d Aktivitäten.',
            count(self::COMPANIES),
            count(self::CONTACTS),
            count(self::DEALS),
            count(self::ACTIVITIES),
        ));

        return Command::SUCCESS;
    }
}
