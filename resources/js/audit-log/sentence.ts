import { t } from '@/audit-log/t';
import { auditLog } from '@/i18n/fr/audit-log';

type Entry = App.Domains.Compliance.Public.Data.AuditLogEntryData;
type Key = keyof typeof auditLog;

const permissionKey = (permission: string | null): Key =>
    `audit.permission.${permission ?? ''}` in auditLog
        ? (`audit.permission.${permission}` as Key)
        : 'audit.permission.unknown';

const ruleKey = (rule: string | null): Key =>
    `audit.rule.${rule ?? ''}` in auditLog
        ? (`audit.rule.${rule}` as Key)
        : 'audit.rule.unknown';

/** La clé de phrase de l'action ; le +1 dépend de `allowed`. Exhaustif : une action ajoutée côté serveur casse la compilation. */
const sentenceKey = (entry: Entry): Key => {
    switch (entry.action) {
        case 'plus_one.allowance_set':
            return entry.allowed === false
                ? 'audit.sentence.plus_one.denied'
                : 'audit.sentence.plus_one.allowed';
        case 'grant.added':
        case 'grant.removed':
        case 'grant.refused':
        case 'group.member_added':
        case 'group.member_removed':
        case 'group.member_refused':
        case 'household.deleted':
        case 'household.delete_refused':
        case 'household.update_refused':
        case 'household.merged':
        case 'person.moved':
        case 'invitation_link.created':
        case 'invitation_link.regenerated':
        case 'invitation_link.revoked':
        case 'invitation_link.revealed':
        case 'invitation_link.moved':
        case 'qr_pdf.requested':
        case 'qr_pdf.downloaded':
        case 'event.deleted':
        case 'member.removed':
        case 'wedding.created_by_admin':
        case 'access_link.issued':
        case 'access_link.accepted':
        case 'access_link.expired':
        case 'access_link.revoked':
        case 'access_link.auto_revoked':
        case 'consent.text_unpublished':
        case 'person_health.read':
        case 'person_health.corrected':
        case 'person_health.cleared':
            return `audit.sentence.${entry.action}` as Key;
    }
};

/** La phrase d'une ligne du journal : les noms viennent du serveur, jamais d'un identifiant. */
export function sentenceOf(entry: Entry): string {
    const actor = entry.byPlatformAdmin
        ? t('audit.actor.platform')
        : (entry.actorName ?? t('audit.actor.unknown'));

    return t(sentenceKey(entry), {
        actor,
        subject:
            entry.subjectName ??
            (entry.subjectType === 'household' || entry.subjectType === 'group'
                ? t('audit.subject.removed')
                : t('audit.person.unknown')),
        person: entry.personName ?? t('audit.person.unknown'),
        permission: t(permissionKey(entry.permission)),
        count: entry.count ?? 0,
    });
}

/** Le motif d'un refus (règle de protection), ou `null` pour une action qui a abouti. */
export function refusalOf(entry: Entry): string | null {
    return entry.action.endsWith('refused')
        ? t('audit.refusedDetail', { reason: t(ruleKey(entry.rule)) })
        : null;
}
