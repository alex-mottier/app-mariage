<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public;

use App\Domains\Access\Public\GrantSource;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;

/**
 * Actions sensibles journalisées (S12, S9, S10, S11), en code : une valeur par intention, jamais une chaîne libre.
 * Les exports et les contournements de l'admin plateforme ajouteront leurs cas avec leurs tâches.
 */
enum AuditAction: string
{
    case GrantAdded = 'grant.added';
    case GrantRemoved = 'grant.removed';
    case GrantRefused = 'grant.refused';
    case GroupMemberAdded = 'group.member_added';
    case GroupMemberRefused = 'group.member_refused';
    case GroupMemberRemoved = 'group.member_removed';
    case HouseholdDeleted = 'household.deleted';
    case HouseholdDeleteRefused = 'household.delete_refused';
    case HouseholdUpdateRefused = 'household.update_refused';
    case HouseholdsMerged = 'household.merged';
    case PersonMoved = 'person.moved';
    case InvitationLinkCreated = 'invitation_link.created';
    case InvitationLinkRegenerated = 'invitation_link.regenerated';
    case InvitationLinkRevoked = 'invitation_link.revoked';
    case InvitationLinkRevealed = 'invitation_link.revealed';
    case InvitationLinkMoved = 'invitation_link.moved';
    case QrPdfRequested = 'qr_pdf.requested';
    case QrPdfDownloaded = 'qr_pdf.downloaded';
    case EventDeleted = 'event.deleted';
    case PlusOneAllowanceSet = 'plus_one.allowance_set';
    case MemberRemoved = 'member.removed';
    case WeddingCreatedByAdmin = 'wedding.created_by_admin';
    case AccessLinkIssued = 'access_link.issued';
    case AccessLinkAccepted = 'access_link.accepted';
    case AccessLinkExpired = 'access_link.expired';
    case AccessLinkRevoked = 'access_link.revoked';
    case AccessLinkAutoRevoked = 'access_link.auto_revoked';
    case ConsentTextUnpublished = 'consent.text_unpublished';
    case PersonHealthRead = 'person_health.read';
    case PersonHealthCorrected = 'person_health.corrected';
    case PersonHealthCleared = 'person_health.cleared';

    /**
     * Liste blanche des clés de `meta` de l'action (S12) : clé => type. Type = `'uuid'`, `'int'`, `'bool'`, le nom d'une
     * énumération adossée (valeur ou cas admis) ou une liste de constantes. Toute autre clé, toute chaîne libre est refusée
     * par `RecordAuditEvent`. Une nouvelle action déclare ici ses clés avant son premier appelant. Toutes les clés sont
     * facultatives.
     *
     * @return array<string, string|list<string>>
     */
    public function metaSchema(): array
    {
        return match ($this) {
            self::GrantAdded => ['permission' => Permission::class, 'source' => GrantSource::class],
            self::GrantRemoved => ['permission' => Permission::class],
            self::GrantRefused => ['rule' => self::REFUSAL_RULES, 'permission' => Permission::class],
            self::GroupMemberAdded => ['person_id' => 'uuid'],
            self::GroupMemberRemoved => ['person_id' => 'uuid'],
            self::GroupMemberRefused => ['rule' => self::REFUSAL_RULES],
            self::HouseholdDeleted => ['members' => 'int'],
            // 57b : le foyer gardé est le sujet, seul le nombre de personnes réunies est noté (jamais un nom ni une adresse).
            self::HouseholdsMerged => ['members' => 'int'],
            // 57b : le foyer d'arrivée est le sujet, jamais le nom de la personne ni une adresse.
            self::PersonMoved => [],
            self::HouseholdDeleteRefused, self::HouseholdUpdateRefused => ['rule' => ['linked_account']],
            // Jamais le jeton ni son empreinte (S2, m47) : le foyer est le sujet, rien d'autre.
            self::InvitationLinkCreated, self::InvitationLinkRegenerated, self::InvitationLinkRevoked, self::InvitationLinkRevealed => [],
            // 57b : le lien passe du foyer fusionné (meta) au foyer gardé (sujet) ; identifiants seulement, jamais le jeton.
            self::InvitationLinkMoved => ['from_household_id' => 'uuid'],
            // Le PDF porte les liens de tous les foyers : l'export est le sujet, seul le nombre de foyers est noté, jamais un lien.
            self::QrPdfRequested => ['households' => 'int'],
            self::QrPdfDownloaded => [],
            // Un événement supprimé alors que des invités y avaient répondu (m85) : seul le nombre de réponses perdues est noté.
            self::EventDeleted => ['responses' => 'int'],
            // Le droit au +1 d'une personne (le sujet) : accordé ou retiré, jamais son nom.
            self::PlusOneAllowanceSet => ['allowed' => 'bool'],
            // Un membre retiré de l'équipe : l'appartenance est le sujet, jamais le compte ni la personne.
            self::MemberRemoved => [],
            // Un mariage créé depuis la console plateforme (S11) : le mariage est le sujet, jamais les prénoms ni la date.
            self::WeddingCreatedByAdmin => [],
            // Un lien d'accès à usage unique (S1, S11) : le lien est le sujet, seul le préréglage est noté, jamais le jeton ni son empreinte.
            self::AccessLinkIssued, self::AccessLinkAccepted, self::AccessLinkExpired, self::AccessLinkRevoked, self::AccessLinkAutoRevoked => ['preset' => MembershipPreset::class],
            // Une donnée de santé refusée faute de texte de consentement publié (S12) : seule la finalité (constante) est notée.
            self::ConsentTextUnpublished => ['purpose' => ['health_allergies', 'health_on_behalf']],
            // Lecture, correction ou effacement des allergies par un organisateur (S12, m389) : la personne et l'acteur, jamais la valeur.
            self::PersonHealthRead, self::PersonHealthCorrected, self::PersonHealthCleared => ['person_id' => 'uuid'],
        };
    }

    /** Règles de refus connues des Actions de droits. */
    private const array REFUSAL_RULES = ['not_held', 'own_rights', 'not_allowed', 'last_couple', 'couple_only'];
}
