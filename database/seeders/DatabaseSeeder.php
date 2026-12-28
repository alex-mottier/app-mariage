<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Access\Public\Actions\AddPeopleToGroup;
use App\Domains\Access\Public\Actions\CopyInvitationLink;
use App\Domains\Access\Public\Actions\CreateGroup;
use App\Domains\Access\Public\Actions\CreateWeddingAsPlatformAdmin;
use App\Domains\Access\Public\Actions\EnsureMembership;
use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Actions\InviteCoOrganizer;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\CountPendingAccessLinks;
use App\Domains\Access\Public\Queries\ListGroupMemberships;
use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\Actions\SyncConsentTexts;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Domains\Compliance\Public\Queries\CountPlatformAuditEvents;
use App\Domains\Compliance\Public\Queries\ListAuditEvents;
use App\Domains\Compliance\Public\Queries\ListAuditLog;
use App\Domains\Compliance\Public\Queries\ShowConsentText;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Actions\CreateEvent;
use App\Domains\Core\Public\Data\EventInput;
use App\Domains\Core\Public\Data\NewWeddingInput;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Actions\CreatePerson;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\RecordPersonHealth;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Actions\SetPlusOneAllowance;
use App\Domains\Guests\Public\Actions\SetRsvpDeadline;
use App\Domains\Guests\Public\Actions\SubmitRsvp;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HealthChange;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use App\Domains\Guests\Public\Queries\HasRecordedAllergies;
use App\Domains\Guests\Public\Queries\ShowHousehold;
use App\Domains\Guests\Public\Queries\ShowHouseholdRsvp;
use App\Domains\Site\Public\Actions\ApplyStarterSite;
use App\Domains\Site\Public\Actions\SaveSiteDraft;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Données fictives de développement (jamais de vraies personnes). Idempotent.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Refusing to seed fictitious data outside the local and testing environments.');
        }

        // Sites invités de la pile locale : https://demo.<GUEST_DOMAIN> et https://autre.<GUEST_DOMAIN> (deux sites
        // pour `make check-cookies`). Sans mariage, un site invité répond 404.
        $this->demoCreatedFromConsole();
        $demo = $this->identified('demo', 'Léa', 'Marc', '2027-06-13', 'Cully, Lavaux');
        $autre = $this->identified('autre', 'Sofia', 'Nathan', '2027-04-24', 'Gruyères');

        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['name' => 'Test User', 'email' => 'test@example.com'])->getAttributes(),
        );

        // `test@example.com` est membre des deux mariages (le sélecteur de mariage s'affiche) ; `l'Action est idempotente.
        foreach ([$demo, $autre] as $wedding) {
            app(EnsureMembership::class)($wedding, $user, MembershipPreset::Couple);
        }

        $this->guests($demo);
        $this->soloGuest($demo, $user);
        $this->coOrganizer($demo);
        $this->removableMember($demo);
        $this->demoTeam($demo);
        $this->demoAccessLink($demo, $user);
        $this->demoLinkForGuest($demo, $user);
        $this->guests($autre, [
            'Famille Dubois' => [['Élise', 'Dubois', PersonKind::Adult], ['Karim', 'Dubois', PersonKind::Adult], ['Lina', 'Dubois', PersonKind::Child]],
            'Thomas Blanc' => [['Thomas', 'Blanc', PersonKind::Adult]],
        ]);

        $this->agenda($demo, $user, [
            'Famille de la mariée' => ['Claire Rochat', 'Julien Rochat', 'Zoé Rochat', 'Anh Nguyen', 'Mai Nguyen'],
            'Famille du marié' => ['Marie Martin', 'Paul Martin'],
            'Amis' => ['Hugo Bernard'],
            'Collègues' => ['Anouk Zeller'],
        ], [
            'Cérémonie' => new EventInput('Cérémonie', 'Temple de Cully', 'Place du Temple, 1096 Cully', '2027-06-13T15:00', '2027-06-13T16:00'),
            'Vin d\'honneur' => new EventInput('Vin d\'honneur', 'Caveau de Cully', 'Quai Forel, 1096 Cully', '2027-06-13T16:30', '2027-06-13T18:30'),
            'Dîner' => new EventInput('Dîner', 'Salle des Mariadoules', 'Route de la Corniche, 1096 Cully', '2027-06-13T19:30', '2027-06-14T01:00'),
            'Brunch du lendemain' => new EventInput('Brunch du lendemain', 'Domaine de Lavaux', 'Chemin des Vignes, 1096 Cully', '2027-06-14T10:30', '2027-06-14T13:00'),
        ], [
            'Famille de la mariée' => ['Cérémonie', 'Vin d\'honneur', 'Dîner', 'Brunch du lendemain'],
            'Famille du marié' => ['Cérémonie', 'Vin d\'honneur', 'Dîner', 'Brunch du lendemain'],
            'Amis' => ['Cérémonie', 'Vin d\'honneur', 'Dîner'],
            'Collègues' => ['Vin d\'honneur'],
        ], [
            // Un enfant de la famille n'est pas invité au dîner ; une collègue l'est en plus de son groupe.
            ['Dîner', 'Zoé Rochat', false],
            ['Dîner', 'Anouk Zeller', true],
        ], ['Famille Rochat', 'Famille Nguyen', 'Hugo Bernard']);

        $this->agenda($autre, $user, [
            'Famille de la mariée' => ['Élise Dubois', 'Karim Dubois', 'Lina Dubois'],
            'Amis' => ['Thomas Blanc'],
        ], [
            'Cérémonie' => new EventInput('Cérémonie', 'Chapelle de Gruyères', null, '2027-04-24T14:00', '2027-04-24T15:00'),
            'Dîner' => new EventInput('Dîner', 'Château de Gruyères', null, '2027-04-24T19:00', '2027-04-25T00:00'),
        ], [
            'Famille de la mariée' => ['Cérémonie', 'Dîner'],
            'Amis' => ['Cérémonie'],
        ], [
            ['Dîner', 'Lina Dubois', false],
        ], ['Famille Dubois']);

        $this->guestWithGroupOnCreate($demo, $user);
        $this->plusOneAllowanceForCamille($demo, $user);
        $this->rsvp($demo, '2027-05-01', 'Famille Rochat');
        $this->plusOneAllowanceForHugo($demo, $user);
        $this->changedAnswersForMartin($demo);
        $this->partialAnswersForNguyen($demo);
        $this->starterSite($demo);
        $this->sanitizedSiteDraft($demo);
        $this->platformAdmin();
        $this->platformAuditSample();
        $this->auditLogSample($demo, $user);
        $this->auditLogBurst($demo, $user);
        $this->consentTexts();
        $this->allergiesForCamille($demo);
        $this->householdAddresses($demo, $user);
        $this->sharedAddressHouseholds($demo, $user);
        $this->allergiesFromHouseholdLink($demo);
        $this->coupleWithTwoFactor($demo);
    }

    /**
     * Un marié avec le code à deux étapes activé (23b) : `2fa@example.com`, mot de passe `password`. Code de l'appli :
     * secret `JBSWY3DPEHPK3PXP` (démo seulement) ; codes de secours `demo-recovery-1` à `demo-recovery-8`. Idempotent.
     */
    private function coupleWithTwoFactor(Wedding $wedding): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => '2fa@example.com'],
            User::factory()->make(['name' => 'Marié avec code', 'email' => '2fa@example.com'])->getAttributes(),
        );

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $user->forceFill([
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(array_map(fn (int $n): string => "demo-recovery-{$n}", range(1, 8)), JSON_THROW_ON_ERROR)),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        app(EnsureMembership::class)($wedding, $user, MembershipPreset::Couple);
    }

    /**
     * Textes de consentement provisoires (44b) : publiés via l'Action, une nouvelle version seulement si le texte a changé. Idempotent.
     */
    private function consentTexts(): void
    {
        app(SyncConsentTexts::class)();
    }

    /**
     * Allergies d'un membre de la Famille Nguyen (tâche 34b2), saisies comme depuis le lien du foyer : `SubmitRsvp`, pour le compte
     * de la personne qui saisit. Idempotent ; sans textes publiés ou sans la famille, rien n'est écrit.
     */
    private function allergiesFromHouseholdLink(Wedding $wedding): void
    {
        app(WeddingContext::class)->run($wedding, function (): void {
            $household = Household::query()->where('name', 'Famille Nguyen')->first();
            $allergies = app(ShowConsentText::class)('health_allergies');
            $onBehalf = app(ShowConsentText::class)('health_on_behalf');
            $form = $household === null ? null : app(ShowHouseholdRsvp::class)($household->id);

            if ($household === null || $allergies === null || $onBehalf === null || $form === null || $form->health === null) {
                return;
            }

            // Le membre saisi pour le compte d'un autre : tout autre que la personne qui saisit côté serveur (`enteredById`).
            $enteredById = $form->health->enteredById;
            $member = collect($form->people)->first(fn ($person): bool => $person->id !== $enteredById);

            if ($member !== null && ! app(HasRecordedAllergies::class)($member->id)) {
                app(SubmitRsvp::class)($household->id, [], [], [new HealthChange($member->id, 'Lactose', true, $allergies->id, true, $onBehalf->id)]);
            }
        });
    }

    /**
     * Allergies de Camille Rey (tâche 34b1), par l'Action publique `RecordPersonHealth` avec les versions en vigueur des textes.
     * Idempotent : rien n'est écrit si une valeur existe déjà ; une Camille absente est ignorée.
     */
    /**
     * Allergies de Camille Rey (tâche 34b1), par l'Action publique `RecordPersonHealth` avec les versions en vigueur des textes.
     * Idempotent : rien n'est écrit si une valeur existe déjà ; une Camille absente est ignorée.
     */
    private function allergiesForCamille(Wedding $wedding): void
    {
        app(WeddingContext::class)->run($wedding, function (): void {
            $camille = Person::query()->where('first_name', 'Camille')->where('last_name', 'Rey')->first();
            $text = app(ShowConsentText::class)('health_allergies');

            if ($camille instanceof Person && $text !== null && ! app(HasRecordedAllergies::class)($camille->id)) {
                app(RecordPersonHealth::class)($camille->id, new PersonHealthInput('Arachides, fruits à coque', true, $text->id));
            }
        });
    }

    /**
     * Le mariage `demo` est créé par l'Action de la console (tâche 22b1) quand il n'existe pas encore, sous le compte de l'équipe de
     * démo ; `identified()` complète ensuite ce qui manque. Aucun événement de base ici : `agenda()` crée ceux de la démo. Idempotent.
     */
    private function demoCreatedFromConsole(): void
    {
        $this->platformAdmin();

        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $exists = Wedding::query()->where('slug', 'demo')->exists();

        if (! $exists) {
            app(CreateWeddingAsPlatformAdmin::class)($admin, new NewWeddingInput('demo', 'Léa', 'Marc', '2027-06-13', []));
        }
    }

    /**
     * Un compte de l'équipe pour la console `admin.` (tâche 22a) : `admin@example.com`, mot de passe de la fabrique, sans
     * aucune appartenance à un mariage (la console est sa seule porte, S11). `is_platform_admin` n'est pas assignable en masse :
     * posé par `forceFill`, comme tout ce qui sort de la console. Idempotent.
     */
    private function platformAdmin(): void
    {
        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@example.com'],
            User::factory()->make(['name' => 'Équipe Démo', 'email' => 'admin@example.com'])->getAttributes(),
        );

        if (! $admin->is_platform_admin) {
            $admin->forceFill(['is_platform_admin' => true])->save();
        }
    }

    /**
     * Quelques lignes du journal de la plateforme (tâche 23a3), par l'Action publique, pour voir une connexion réussie et une
     * échouée de l'équipe de démo. Idempotent : rien n'est ajouté si le journal contient déjà une connexion échouée (la création du mariage de démo y écrit aussi une ligne).
     */
    private function platformAuditSample(): void
    {
        $admin = User::query()->where('email', 'admin@example.com')->first();

        if (! $admin instanceof User || app(CountPlatformAuditEvents::class)(PlatformAuditAction::LoginFailed) > 0) {
            return;
        }

        $record = app(RecordPlatformAuditEvent::class);
        $record(PlatformAuditAction::LoginFailed, null, null, ['email_fp' => RecordPlatformAuditEvent::fingerprint('inconnu@example.com')]);
        $record(PlatformAuditAction::LoginSucceeded, null, $admin);
    }

    /**
     * Groupes, événements, invitations par groupe, exceptions par personne et liens d'invitation d'un mariage de démo
     * (tâches 26 à 28a), par les Actions publiques. Chaque étape est idempotente : un second passage ne crée rien, et une
     * personne ou un foyer absent (base semée avant, ou supprimé à la main) est ignoré. Aucun jeton n'est lu ni affiché.
     *
     * @param  array<string, list<string>>  $groups  nom du groupe => « Prénom Nom » de ses membres
     * @param  array<string, EventInput>  $events  nom de l'événement => saisie
     * @param  array<string, list<string>>  $invitations  nom du groupe => noms des événements
     * @param  list<array{string, string, bool}>  $exceptions  [événement, « Prénom Nom », invité ?]
     * @param  list<string>  $linkedHouseholds  noms des foyers qui reçoivent un lien d'invitation actif
     */
    private function agenda(Wedding $wedding, User $user, array $groups, array $events, array $invitations, array $exceptions, array $linkedHouseholds): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user, $groups, $events, $invitations, $exceptions, $linkedHouseholds): void {
            $groupIds = [];
            foreach (array_keys($groups) as $name) {
                $groupIds[$name] = $this->groupId($name) ?? app(CreateGroup::class)($user, $name);
            }

            $people = [];
            foreach (Person::query()->get() as $person) {
                $people[$person->first_name.' '.$person->last_name] = $person->id;
            }

            foreach ($groups as $name => $members) {
                $ids = array_values(array_filter(array_map(fn (string $member): ?string => $people[$member] ?? null, $members)));
                if ($ids !== []) {
                    app(AddPeopleToGroup::class)($user, $groupIds[$name], $ids);
                }
            }

            $eventIds = [];
            foreach (app(ListEvents::class)()->events as $event) {
                $eventIds[$event->name] = $event->id;
            }
            foreach ($events as $name => $input) {
                $eventIds[$name] ??= app(CreateEvent::class)($input);
            }

            foreach ($invitations as $group => $eventNames) {
                foreach ($eventNames as $eventName) {
                    app(InviteGroupToEvent::class)($eventIds[$eventName], $groupIds[$group]);
                }
            }

            foreach ($exceptions as [$eventName, $member, $invited]) {
                if (isset($people[$member])) {
                    app(SetPersonEventException::class)($eventIds[$eventName], $people[$member], $invited);
                }
            }

            foreach ($linkedHouseholds as $name) {
                $household = Household::query()->where('name', $name)->first();
                if ($household !== null) {
                    app(IssueInvitationLink::class)($user, $household->id);
                }
            }
        });
    }

    /**
     * Un co-organisateur du mariage `demo` (`coorganisateur@example.com`, mot de passe de la fabrique), sans `team.manage` :
     * il ne peut ni accorder ni retirer de droits (tâche 55a).
     * Idempotent (l'appartenance existante est conservée).
     */
    private function coOrganizer(Wedding $wedding): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'coorganisateur@example.com'],
            User::factory()->make(['name' => 'Co-organisateur Démo', 'email' => 'coorganisateur@example.com'])->getAttributes(),
        );

        app(EnsureMembership::class)($wedding, $user, MembershipPreset::CoOrganizer);
    }

    /**
     * Un second co-organisateur du mariage `demo` (`membre-retirable@example.com`), sans droit d'équipe, à retirer de l'équipe
     * pour essayer `RemoveMember` (tâche 55b1, sans écran : l'écran arrive avec la 55b2). Idempotent, par `EnsureMembership`.
     */
    private function removableMember(Wedding $wedding): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'membre-retirable@example.com'],
            User::factory()->make(['name' => 'Membre Retirable Démo', 'email' => 'membre-retirable@example.com'])->getAttributes(),
        );

        app(EnsureMembership::class)($wedding, $user, MembershipPreset::CoOrganizer);
    }

    /**
     * Complète l'équipe du mariage `demo` pour l'écran Équipe (tâche 55b2c) : un second compte des mariés (`marc@example.com`,
     * on peut alors retirer un marié) et un co-organisateur avec le budget (`budget@example.com`), qui s'ajoutent aux deux
     * co-organisateurs déjà semés. Idempotent, par `EnsureMembership`.
     */
    private function demoTeam(Wedding $wedding): void
    {
        foreach ([
            ['marc@example.com', 'Marc Démo', MembershipPreset::Couple],
            ['budget@example.com', 'Organisateur Budget Démo', MembershipPreset::CoOrganizerWithBudget],
        ] as [$email, $name, $preset]) {
            $user = User::query()->firstOrCreate(['email' => $email], User::factory()->make(['name' => $name, 'email' => $email])->getAttributes());

            app(EnsureMembership::class)($wedding, $user, $preset);
        }
    }

    /**
     * Un lien d'accès à usage unique en attente pour le mariage de démo (tâche 22c1), émis par les Actions publiques. Idempotent :
     * rien n'est émis tant qu'un lien reste utilisable (le jeton n'est relisible nulle part, il est affiché une seule fois).
     */
    private function demoAccessLink(Wedding $wedding, User $issuer): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($issuer): void {
            if (app(CountPendingAccessLinks::class)() > 0) {
                return;
            }

            $issued = app(InviteCoOrganizer::class)($issuer, MembershipPreset::CoOrganizer, new \DateInterval('P7D'));
            $this->command?->info('Demo access link (single use, 7 days): '.route('access-link.show', ['token' => $issued->token]));
        });
    }

    /**
     * Un lien d'accès en attente lié à une invitée (Odile Démo, tâche 55c2b), par les Actions publiques : supprimer son foyer
     * depuis les invités révoque le lien et inscrit « annulé automatiquement » au journal. Idempotent : rien n'est émis si Odile existe déjà.
     */
    private function demoLinkForGuest(Wedding $wedding, User $issuer): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($issuer): void {
            if (Person::query()->where('first_name', 'Odile')->where('last_name', 'Démo')->exists()) {
                return;
            }

            $personId = app(CreatePerson::class)($issuer, new PersonInput(firstName: 'Odile', lastName: 'Démo', kind: PersonKind::Adult, email: null, phone: null));
            app(InviteCoOrganizer::class)($issuer, MembershipPreset::CoOrganizer, new \DateInterval('P7D'), $personId);
        });
    }

    /**
     * Date limite de réponse et quelques réponses du mariage de démo (tâche 32a), par les Actions publiques. Idempotent : la date
     * n'est posée que si elle manque, un foyer qui a déjà répondu n'est pas retouché, et rien n'est écrit une fois la date passée.
     * Le foyer répond oui à tout, sauf l'enfant qui dit non à son dernier événement ; les autres foyers n'ont pas encore répondu.
     */
    private function rsvp(Wedding $wedding, string $deadline, string $householdName): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($wedding, $deadline, $householdName): void {
            if ($wedding->rsvp_deadline === null) {
                app(SetRsvpDeadline::class)($deadline);
            }

            $household = Household::query()->where('name', $householdName)->first();
            $form = $household === null ? null : app(ShowHouseholdRsvp::class)($household->id);

            if ($household === null || $form === null || ! $form->open) {
                return;
            }

            $answers = [];

            foreach ($form->people as $person) {
                foreach ($person->answers as $index => $answer) {
                    if ($answer->status !== null) {
                        return;
                    }

                    $answers[] = new RsvpAnswerInput($person->id, $answer->eventId, ! ($person->isChild && $index === array_key_last($person->answers)));
                }
            }

            if ($answers !== []) {
                app(SubmitRsvp::class)($household->id, $answers);
            }
        });
    }

    /**
     * Réponses par événement (tâche 35a) : le foyer Martin répond oui à tout, puis Paul change d'avis pour son dernier événement ;
     * son historique compte donc deux envois. Les autres foyers restent « sans réponse ». Idempotent : un foyer qui a déjà un envoi
     * n'est pas retouché. Passe par l'Action publique `SubmitRsvp`, donc ne fait rien une fois la date limite passée.
     */
    private function changedAnswersForMartin(Wedding $wedding): void
    {
        app(WeddingContext::class)->run($wedding, function (): void {
            $household = Household::query()->where('name', 'Famille Martin')->first();
            $form = $household === null ? null : app(ShowHouseholdRsvp::class)($household->id);

            if ($household === null || $form === null || ! $form->open) {
                return;
            }

            $first = [];
            $second = [];

            foreach ($form->people as $person) {
                foreach ($person->answers as $index => $answer) {
                    if ($answer->status !== null) {
                        return;
                    }

                    $first[] = new RsvpAnswerInput($person->id, $answer->eventId, true);
                    $second[] = new RsvpAnswerInput($person->id, $answer->eventId, ! ($person->firstName === 'Paul' && $index === array_key_last($person->answers)));
                }
            }

            foreach ([$first, $second] as $send) {
                if ($send !== []) {
                    app(SubmitRsvp::class)($household->id, $send);
                }
            }
        });
    }

    /**
     * Réponses partielles (tâche 35b) : dans la famille Nguyen, Anh répond oui à ses événements, pas Mai ;
     * la liste des invités montre « 1/2 » et le foyer reste en attente. Idempotent : un foyer qui a déjà une réponse n'est pas
     * retouché. Passe par l'Action publique `SubmitRsvp`, donc ne fait rien une fois la date limite passée.
     */
    private function partialAnswersForNguyen(Wedding $wedding): void
    {
        app(WeddingContext::class)->run($wedding, function (): void {
            $household = Household::query()->where('name', 'Famille Nguyen')->first();
            $form = $household === null ? null : app(ShowHouseholdRsvp::class)($household->id);

            if ($household === null || $form === null || ! $form->open) {
                return;
            }

            $answers = [];

            foreach ($form->people as $person) {
                foreach ($person->answers as $answer) {
                    if ($answer->status !== null) {
                        return;
                    }

                    if ($person->firstName === 'Anh') {
                        $answers[] = new RsvpAnswerInput($person->id, $answer->eventId, true);
                    }
                }
            }

            if ($answers !== []) {
                app(SubmitRsvp::class)($household->id, $answers);
            }
        });
    }

    /**
     * Anouk Zeller, une invitée seule du mariage `demo` : un foyer d'une personne à son nom, créé par l'Action publique
     * (tâche 24e1, tout invité a un foyer). Idempotent : une Anouk déjà là (base semée avant, rattachée par migration) suffit.
     */
    private function soloGuest(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            if (Person::query()->where('first_name', 'Anouk')->where('last_name', 'Zeller')->exists()) {
                return;
            }

            app(CreatePerson::class)($user, new PersonInput(firstName: 'Anouk', lastName: 'Zeller', kind: PersonKind::Adult, email: null, phone: null));
        });
    }

    /**
     * Camille Rey, une invitée du mariage `demo` créée avec ses groupes d'un coup (tâche 24f : la création et l'ajout aux
     * groupes passent par `CreatePerson` et `AddPeopleToGroup`, dans la même transaction). Les groupes viennent de `agenda`.
     * Idempotent : une Camille déjà là, ou un groupe absent, laisse la base telle quelle.
     */
    private function guestWithGroupOnCreate(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            $groupIds = array_values(array_filter([$this->groupId('Amis'), $this->groupId('Collègues')]));

            if ($groupIds === [] || Person::query()->where('first_name', 'Camille')->where('last_name', 'Rey')->exists()) {
                return;
            }

            app(CreatePerson::class)($user, new PersonInput(firstName: 'Camille', lastName: 'Rey', kind: PersonKind::Adult, email: null, phone: null, groupIds: $groupIds));
        });
    }

    /**
     * Camille Rey, invitée seule, a droit à un +1 (non saisi), pour voir le +1 dans le mariage `demo` (tâche 32c1) : par
     * l'Action publique `SetPlusOneAllowance`. Idempotent (un accord déjà donné ne change rien) ; une Camille absente est ignorée.
     */
    private function plusOneAllowanceForCamille(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            $camille = Person::query()->where('first_name', 'Camille')->where('last_name', 'Rey')->first();

            if ($camille instanceof Person) {
                app(SetPlusOneAllowance::class)($user, $camille->id, true);
            }
        });
    }

    /**
     * Hugo Bernard a droit à un +1 que son foyer n'a pas encore saisi (tâche 32d) : `demo:invitation demo --household="Hugo Bernard"` puis
     * `/repondre` montre « Venez-vous accompagné(e) ? ». Par l'Action publique `SetPlusOneAllowance`, idempotent ; un Hugo absent est ignoré.
     */
    private function plusOneAllowanceForHugo(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            $hugo = Person::query()->where('first_name', 'Hugo')->where('last_name', 'Bernard')->first();

            if ($hugo instanceof Person) {
                app(SetPlusOneAllowance::class)($user, $hugo->id, true);
            }
        });
    }

    /**
     * Quelques lignes pour le journal d'audit du mariage `demo` (tâche 55d), par les Actions publiques : un droit accordé au groupe
     * « Amis » et le lien d'invitation de la famille Rochat affiché (« Copier le lien ») (`/w/demo/audit-log`, compte des mariés). Idempotent : l'octroi
     * l'est par lui-même, l'affichage du lien n'a lieu que si le journal n'en porte pas encore.
     */
    private function auditLogSample(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            $friends = $this->groupId('Amis');

            if ($friends !== null) {
                app(GrantPermission::class)($user, Permission::GuestsView, groupId: $friends);
            }

            $household = Household::query()->where('name', 'Famille Rochat')->first();
            $revealed = collect(app(ListAuditEvents::class)($user, ListAuditEvents::MAX))->contains(fn ($event): bool => $event->action === AuditAction::InvitationLinkRevealed);

            if ($household instanceof Household && ! $revealed) {
                app(CopyInvitationLink::class)($user, $household->id);
            }
        });
    }

    /**
     * Une rafale d'affichages du lien d'invitation (tâche 55c3), par l'Action publique : le journal du mariage `demo` dépasse
     * deux pages (`ListAuditLog::LIMIT`, 3 pages en démo) et la pagination y est visible, l'octroi de droit du début ne tenant plus sur la
     * première page. Idempotent : on complète seulement jusqu'à `ListAuditLog::LIMIT * 2 + 5` lignes.
     */
    private function auditLogBurst(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            $household = Household::query()->where('name', 'Famille Rochat')->first();

            if (! $household instanceof Household) {
                return;
            }

            $missing = ListAuditLog::LIMIT * 2 + 5 - count(app(ListAuditEvents::class)($user, ListAuditEvents::MAX));

            for ($i = 0; $i < $missing; $i++) {
                app(CopyInvitationLink::class)($user, $household->id);
            }
        });
    }

    /** Site de départ du mariage `demo` (39a3) : posé par l'Action publique si la page d'accueil n'existe pas encore. Idempotent. */
    private function starterSite(Wedding $wedding): void
    {
        app(WeddingContext::class)->run($wedding, fn (): bool => app(ApplyStarterSite::class)());
    }

    /**
     * Adresses postales de démonstration (57a), posées par `UpdateHousehold` sur des foyers sans adresse. Idempotent.
     */
    private function householdAddresses(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            $addresses = ['Famille Rochat' => 'Chemin des Vignes 12, 1096 Cully', 'Famille Martin' => 'Rue du Lac 4, 1800 Vevey'];

            foreach ($addresses as $name => $address) {
                $household = Household::query()->where('name', $name)->first();
                $data = $household === null || $household->address !== null ? null : app(ShowHousehold::class)($household->id);

                if ($household === null || $data === null) {
                    continue;
                }

                $members = array_map(fn ($member): HouseholdMemberInput => new HouseholdMemberInput($member->id, $member->firstName, $member->lastName, $member->kind, $member->email, $member->phone), $data->members);
                $seen = array_map(fn ($member): string => $member->id, $data->members);

                app(UpdateHousehold::class)($user, $household->id, new HouseholdInput($data->name, $data->email, $data->phone, $members, $seen, $address));
            }
        });
    }

    /**
     * Deux foyers qui partagent une adresse (écrite de deux façons) pour voir la proposition de fusion (57b) ; non fusionnés.
     * Idempotent : rien n'est créé si le premier existe déjà.
     */
    private function sharedAddressHouseholds(Wedding $wedding, User $user): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($user): void {
            if (Household::query()->where('name', 'Famille Gaillard')->exists()) {
                return;
            }

            $member = fn (string $first, string $last): HouseholdMemberInput => new HouseholdMemberInput(null, $first, $last, PersonKind::Adult, null, null);

            app(CreateHousehold::class)(new HouseholdInput('Famille Gaillard', null, null, [$member('Paul', 'Gaillard')], address: 'Avenue de la Gare 7, 1800 Vevey'), $user);
            app(CreateHousehold::class)(new HouseholdInput('Léa Gaillard', null, null, [$member('Léa', 'Gaillard')], address: 'avenue de la gare 7 - 1800 VEVEY'), $user);
        });
    }

    /**
     * Brouillon d'une page d'essai (`essai-assainissement`) du site `demo` (37a, S4), distincte de `home` qui garde le site de départ (39a3) : un texte volontairement piégé (script, gestionnaire, lien
     * `javascript:`) passe par l'Action, qui l'assainit avant l'écriture. Voir `site_pages.draft` : seul reste le texte sûr. Idempotent.
     */
    private function sanitizedSiteDraft(Wedding $wedding): void
    {
        $common = ['enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none'];

        app(WeddingContext::class)->run($wedding, function () use ($common): void {
            app(SaveSiteDraft::class)('essai-assainissement', (string) json_encode([
                'fr' => [
                    'root' => ['props' => new \stdClass],
                    'content' => [[
                        'type' => 'section',
                        'props' => [
                            'id' => 'accueil', ...$common, 'name' => '', 'layout' => '1', 'gap' => 'md', 'spaceBefore' => 'md', 'spaceAfter' => 'md',
                            'background' => 'none', 'width' => 'centered', 'mobileOrder' => 'normal',
                            'column1' => [[
                                'type' => 'texte',
                                'props' => ['id' => 'texte-demo', ...$common, 'align' => 'left', 'body' => 'Bienvenue à notre mariage.<script>alert(1)</script> <a href="javascript:alert(1)" onclick="x()">Programme</a>'],
                            ]],
                            'column2' => [], 'column3' => [], 'column4' => [],
                        ],
                    ]],
                    'zones' => new \stdClass,
                ],
            ], JSON_UNESCAPED_UNICODE));
        });
    }

    private function groupId(string $name): ?string
    {
        foreach (app(ListGroupMemberships::class)()->groups as $group) {
            if ($group->name === $name) {
                return $group->id;
            }
        }

        return null;
    }

    /**
     * Quelques invités fictifs (tâche 24a ; jeu par défaut = celui du mariage `demo`), seulement si le mariage n'en a aucun : une base déjà
     * semée ou des invités ajoutés à la main ne sont pas touchés.
     *
     * @param  array<string, list<array{string, string, PersonKind}>>|null  $households  foyer => [prénom, nom, type]
     */
    private function guests(Wedding $wedding, ?array $households = null): void
    {
        app(WeddingContext::class)->run($wedding, function () use ($households): void {
            if (Person::query()->exists()) {
                return;
            }

            $households ??= [
                'Famille Rochat' => [['Claire', 'Rochat', PersonKind::Adult], ['Julien', 'Rochat', PersonKind::Adult], ['Zoé', 'Rochat', PersonKind::Child]],
                'Famille Nguyen' => [['Anh', 'Nguyen', PersonKind::Adult], ['Mai', 'Nguyen', PersonKind::Adult]],
                'Famille Martin' => [['Marie', 'Martin', PersonKind::Adult], ['Paul', 'Martin', PersonKind::Adult]],
                'Hugo Bernard' => [['Hugo', 'Bernard', PersonKind::Adult]],
            ];

            foreach ($households as $name => $members) {
                $household = Household::query()->create(['name' => $name]);

                foreach ($members as [$firstName, $lastName, $kind]) {
                    (new Person)->fill(['first_name' => $firstName, 'last_name' => $lastName, 'kind' => $kind])
                        ->forceFill(['household_id' => $household->id])->save();
                }
            }
        });
    }

    /**
     * Crée le mariage fictif s'il manque, et renseigne ses prénoms, sa date et son lieu s'ils sont vides (une base déjà semée
     * avant la tâche 18d les reçoit sans `migrate:fresh`) ; un mariage déjà renseigné n'est pas modifié.
     */
    private function identified(string $slug, string $partnerOne, string $partnerTwo, string $date, string $venue): Wedding
    {
        $wedding = Wedding::query()->firstOrCreate(['slug' => $slug], [
            'partner_one' => $partnerOne,
            'partner_two' => $partnerTwo,
            'wedding_date' => $date,
            'venue' => $venue,
        ]);

        if ($wedding->partner_one === null && $wedding->partner_two === null && $wedding->wedding_date === null) {
            app(WeddingContext::class)->run($wedding, fn (): bool => $wedding->forceFill([
                'partner_one' => $partnerOne,
                'partner_two' => $partnerTwo,
                'wedding_date' => $date,
                'venue' => $wedding->venue ?? $venue,
            ])->save());
        } elseif ($wedding->venue === null) {
            app(WeddingContext::class)->run($wedding, fn (): bool => $wedding->forceFill(['venue' => $venue])->save());
        }

        if (! $wedding->isPublished()) {
            app(WeddingContext::class)->run($wedding, fn (): bool => $wedding->forceFill(['published_at' => now()])->save());
        }

        return $wedding;
    }
}
