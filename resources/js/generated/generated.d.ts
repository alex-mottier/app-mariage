declare namespace App {
namespace Domains {
namespace Access {
namespace Internal {
export type AccountInvitationState = 'pending' | 'accepted' | 'revoked' | 'expired';
}
namespace Public {
export type GrantSource = 'manual' | 'invitation';
export type MembershipPreset = 'couple' | 'co_organizer' | 'co_organizer_budget';
export type Permission = 'guests.view' | 'guests.edit' | 'guests.health.view' | 'rsvp.manage' | 'events.manage' | 'site.edit' | 'site.publish' | 'media.manage' | 'planning.view' | 'planning.edit' | 'budget.view' | 'budget.edit' | 'team.manage' | 'wedding.export' | 'wedding.settings';
namespace Data {
export type GroupData = {
id: string,
name: string,
};
export type GroupMembershipsData = {
groups: App.Domains.Access.Public.Data.GroupData[],
groupIdsByPerson: Record<string, string[]>,
};
export type InvitationLinkData = {
active: boolean,
createdAt: string | null,
};
export type PendingAccessLinkData = {
id: string,
preset: string,
state: string,
createdAt: string,
expiresAt: string,
};
export type PendingAccessLinksData = {
links: App.Domains.Access.Public.Data.PendingAccessLinkData[],
total: number,
};
export type PlatformWeddingData = {
slug: string,
partnerOne: string | null,
partnerTwo: string | null,
date: string | null,
};
export type PlatformWeddingDetailData = {
slug: string,
partnerOne: string | null,
partnerTwo: string | null,
date: string | null,
siteUrl: string,
};
export type TeamData = {
members: App.Domains.Access.Public.Data.TeamMemberData[],
};
export type TeamMemberData = {
membershipId: string,
role: string,
accountName: string | null,
accountEmail: string | null,
personName: string | null,
removable: boolean,
};
export type UserWeddingData = {
slug: string,
partnerOne: string | null,
partnerTwo: string | null,
date: string | null,
pinRank: number | null,
recentRank: number | null,
venue: string | null,
};
}
}
}
namespace Compliance {
namespace Public {
export type AuditAction = 'grant.added' | 'grant.removed' | 'grant.refused' | 'group.member_added' | 'group.member_refused' | 'group.member_removed' | 'household.deleted' | 'household.delete_refused' | 'household.update_refused' | 'household.merged' | 'person.moved' | 'invitation_link.created' | 'invitation_link.regenerated' | 'invitation_link.revoked' | 'invitation_link.revealed' | 'invitation_link.moved' | 'qr_pdf.requested' | 'qr_pdf.downloaded' | 'event.deleted' | 'plus_one.allowance_set' | 'member.removed' | 'wedding.created_by_admin' | 'access_link.issued' | 'access_link.accepted' | 'access_link.expired' | 'access_link.revoked' | 'access_link.auto_revoked' | 'consent.text_unpublished' | 'person_health.read' | 'person_health.corrected' | 'person_health.cleared';
export type PlatformAuditAction = 'login.succeeded' | 'login.failed' | 'login.throttled' | 'totp.enabled' | 'totp.challenge_succeeded' | 'totp.challenge_failed' | 'weddings.listed' | 'wedding.created' | 'access_link.issued' | 'wedding.viewed' | 'access_link.throttled' | 'password_reset.throttled';
namespace Data {
export type AuditEventData = {
readonly id: string,
readonly action: App.Domains.Compliance.Public.AuditAction,
readonly actorUserId: string | null,
readonly byPlatformAdmin: boolean,
readonly subjectType: string | null,
readonly subjectId: string | null,
readonly meta: Record<string | number, any>,
readonly createdAt: string,
readonly cursor: string,
readonly beforeCursor: string,
};
export type AuditLogEntryData = {
readonly id: string,
readonly action: App.Domains.Compliance.Public.AuditAction,
readonly actorName: string | null,
readonly byPlatformAdmin: boolean,
readonly subjectType: string | null,
readonly subjectName: string | null,
readonly personName: string | null,
readonly permission: string | null,
readonly rule: string | null,
readonly count: number | null,
readonly allowed: boolean | null,
readonly createdAt: string,
};
export type AuditLogPageData = {
readonly entries: App.Domains.Compliance.Public.Data.AuditLogEntryData[],
readonly previousCursor: string | null,
readonly nextCursor: string | null,
readonly page: number,
readonly pageCount: number,
};
export type ConsentTextData = {
id: string,
purpose: string,
version: number,
body: string,
publishedAt: string,
};
export type RetentionAnchor = 'wedding_date' | 'created_at' | 'deleted_at';
export type RetentionRuleData = {
readonly key: string,
readonly interval: string,
readonly anchor: App.Domains.Compliance.Public.Data.RetentionAnchor,
};
}
}
}
namespace Core {
namespace Public {
export type PersonKind = 'adult' | 'child';
namespace Data {
export type EventData = {
id: string,
name: string,
venue: string | null,
address: string | null,
startsAt: string | null,
endsAt: string | null,
rsvpEnabled: boolean,
mapUrl: string | null,
};
export type EventListData = {
events: App.Domains.Core.Public.Data.EventData[],
};
}
}
}
namespace Export {
namespace Public {
namespace Data {
export type QrPdfData = {
id: string,
status: App.Domains.Export.Public.Data.QrPdfStatus,
households: number,
skipped: number,
expiresAt: string | null,
};
export type QrPdfStatus = 'queued' | 'processing' | 'ready' | 'failed' | 'expired';
}
}
}
namespace Guests {
namespace Public {
namespace Data {
export type AccessKind = 'opened' | 'preview' | 'answered';
export type AttendanceStatus = 'yes' | 'no';
export type ColumnMapping = {
firstName: number | null,
lastName: number | null,
household: number | null,
kind: number | null,
email: number | null,
phone: number | null,
address: number | null,
};
export type CompanionChangeKind = 'added' | 'renamed' | 'removed';
export type EventInvitationGridData = {
events: App.Domains.Core.Public.Data.EventData[],
groups: App.Domains.Guests.Public.Data.InvitedGroupRowData[],
invited: Record<string, string[]>,
};
export type EventResponseRowData = {
personId: string,
name: string,
householdId: string,
householdName: string,
status: App.Domains.Guests.Public.Data.EventResponseStatus,
answeredAt: string | null,
};
export type EventResponseStatus = 'yes' | 'no' | 'pending';
export type EventResponsesData = {
event: App.Domains.Core.Public.Data.EventData,
yes: number,
no: number,
pending: number,
rows: App.Domains.Guests.Public.Data.EventResponseRowData[],
};
export type GuestFilterOptionData = {
id: string,
name: string,
};
export type GuestHouseholdRowData = {
id: string,
name: string,
members: string[],
groups: string[],
response: App.Domains.Guests.Public.Data.GuestResponseStatus,
answered: number,
total: number,
};
export type GuestImportData = {
id: string,
status: App.Domains.Guests.Public.Data.GuestImportStatus,
rowCount: number,
hasHeader: boolean,
headers: string[],
preview: string[][],
mapping: App.Domains.Guests.Public.Data.ColumnMapping,
householdsCreated: number,
peopleCreated: number,
rowsSkipped: number,
problems: App.Domains.Guests.Public.Data.GuestImportProblemData[],
failureReason: string | null,
};
export type GuestImportPageData = {
maxBytes: number,
maxRows: number,
remainingSlots: number,
current: App.Domains.Guests.Public.Data.GuestImportData | null,
};
export type GuestImportProblemData = {
row: number,
reason: string,
};
export type GuestImportStatus = 'staged' | 'queued' | 'processing' | 'done' | 'failed';
export type GuestListData = {
view: App.Domains.Guests.Public.Data.GuestListView,
householdFilter: string | null,
groupFilter: string | null,
responseFilter: App.Domains.Guests.Public.Data.GuestResponseStatus | null,
people: App.Domains.Guests.Public.Data.GuestPersonRowData[],
households: App.Domains.Guests.Public.Data.GuestHouseholdRowData[],
total: number,
householdOptions: App.Domains.Guests.Public.Data.GuestFilterOptionData[],
groupOptions: App.Domains.Guests.Public.Data.GuestFilterOptionData[],
};
export type GuestListView = 'people' | 'households';
export type GuestPersonRowData = {
id: string,
name: string,
kind: App.Domains.Core.Public.PersonKind,
householdId: string,
householdName: string,
groups: string[],
response: App.Domains.Guests.Public.Data.GuestResponseStatus,
plusOneAllowed: boolean,
plusOneName: string | null,
plusOneOfName: string | null,
};
export type GuestResponseStatus = 'pending' | 'answered' | 'none';
export type HealthTextData = {
id: string,
version: number,
body: string,
};
export type HouseholdData = {
id: string,
name: string,
email: string | null,
phone: string | null,
address: string | null,
members: App.Domains.Guests.Public.Data.HouseholdMemberData[],
};
export type HouseholdEventsData = {
events: App.Domains.Core.Public.Data.EventData[],
eventIdsByPerson: Record<string, string[]>,
exceptions: App.Domains.Guests.Public.Data.PersonEventExceptionData[],
};
export type HouseholdGreetingData = {
firstNames: string[],
};
export type HouseholdHealthFormData = {
allergies: App.Domains.Guests.Public.Data.HealthTextData,
onBehalf: App.Domains.Guests.Public.Data.HealthTextData,
enteredById: string | null,
};
export type HouseholdMemberData = {
id: string,
firstName: string,
lastName: string | null,
kind: App.Domains.Core.Public.PersonKind,
email: string | null,
phone: string | null,
groups: App.Domains.Access.Public.Data.GroupData[],
plusOneAllowed: boolean,
plusOneName: string | null,
plusOneOfName: string | null,
};
export type HouseholdResponseLogData = {
householdId: string,
householdName: string,
submissions: App.Domains.Guests.Public.Data.HouseholdSubmissionData[],
};
export type HouseholdRsvpData = {
deadline: string | null,
open: boolean,
events: App.Domains.Core.Public.Data.EventData[],
people: App.Domains.Guests.Public.Data.RsvpPersonData[],
companions: App.Domains.Guests.Public.Data.RsvpCompanionData[],
health: App.Domains.Guests.Public.Data.HouseholdHealthFormData | null,
};
export type HouseholdSubmissionData = {
id: string,
sentAt: string,
answers: App.Domains.Guests.Public.Data.SubmissionAnswerData[],
companions: App.Domains.Guests.Public.Data.SubmissionCompanionData[],
};
export type HouseholdSuggestionData = {
keepId: string,
address: string,
households: App.Domains.Guests.Public.Data.HouseholdSuggestionMemberData[],
people: number,
fits: boolean,
mixedFamilyNames: boolean,
};
export type HouseholdSuggestionMemberData = {
id: string,
name: string,
people: number,
members: App.Domains.Guests.Public.Data.HouseholdSuggestionPersonData[],
};
export type HouseholdSuggestionPersonData = {
id: string,
firstName: string,
lastName: string | null,
};
export type InvitedEventsData = {
events: App.Domains.Core.Public.Data.EventData[],
eventIdsByPerson: Record<string, string[]>,
};
export type InvitedGroupRowData = {
id: string,
name: string,
peopleCount: number,
};
export type PersonData = {
id: string,
firstName: string,
lastName: string | null,
kind: App.Domains.Core.Public.PersonKind,
email: string | null,
phone: string | null,
householdId: string,
householdName: string,
groups: App.Domains.Access.Public.Data.GroupData[],
plusOneAllowed: boolean,
plusOneName: string | null,
plusOneOfName: string | null,
};
export type PersonEventExceptionData = {
personId: string,
eventId: string,
invited: boolean,
};
export type PersonHealthData = {
personId: string,
allergies: string | null,
readable: boolean,
};
export type RsvpCompanionData = {
personId: string,
bringerFirstName: string,
firstName: string | null,
lastName: string | null,
plusOneId: string | null,
};
export type RsvpDeadlineData = {
deadline: string | null,
open: boolean,
};
export type RsvpEventAnswerData = {
eventId: string,
status: App.Domains.Guests.Public.Data.AttendanceStatus | null,
};
export type RsvpPersonData = {
id: string,
firstName: string,
isChild: boolean,
answers: App.Domains.Guests.Public.Data.RsvpEventAnswerData[],
hasAllergies: boolean,
};
export type RsvpRefusal = 'closed' | 'refused' | 'full' | 'invalid_name' | 'health_refused' | 'health_consent' | 'health_on_behalf' | 'health_too_long' | 'health_stale' | 'health_unavailable';
export type SubmissionAnswerData = {
personName: string | null,
eventName: string | null,
status: App.Domains.Guests.Public.Data.AttendanceStatus,
};
export type SubmissionCompanionData = {
kind: App.Domains.Guests.Public.Data.CompanionChangeKind,
personName: string | null,
};
}
}
}
namespace Home {
namespace Public {
namespace Data {
export type NextActionKey = 'partnerNames' | 'weddingDate' | 'inviteCoOrganizer';
export type WeddingHomeData = {
partnerOne: string | null,
partnerTwo: string | null,
date: string | null,
createdOn: string | null,
venue: string | null,
nextActions: App.Domains.Home.Public.Data.NextActionKey[],
};
}
}
}
}
namespace Http {
namespace Data {
export type AuthData = {
user: App.Http.Data.UserData | null,
};
export type CanData = {
permissions: Record<string, boolean>,
};
export type GuestBlockData = {
id: string,
type: string,
props: Record<string, any>,
data: Record<string, any> | null,
columns: App.Http.Data.GuestBlockData[][] | null,
};
export type GuestConsentTextData = {
purpose: string,
version: number,
body: string,
publishedOn: string,
};
export type GuestHomeRoutesData = {
forget: string,
rsvp: string,
};
export type GuestPrivacyData = {
consents: App.Http.Data.GuestConsentTextData[],
home: string,
};
export type GuestRsvpRoutesData = {
submit: string,
forget: string,
home: string,
};
export type GuestRsvpStatusData = {
open: boolean,
answered: boolean,
};
export type GuestWeddingData = {
partnerOne: string | null,
partnerTwo: string | null,
};
export type UserData = {
name: string,
email: string,
emailVerified: boolean,
};
}
}
namespace Support {
namespace Blocks {
export type SiteLocale = 'fr' | 'en' | 'de' | 'it';
}
namespace Hosts {
export type HostGroup = 'app' | 'admin' | 'guest';
}
namespace Spreadsheet {
export type SpreadsheetFormat = 'csv' | 'xlsx';
}
}
}
declare namespace Illuminate {
export type CursorPaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
path: string,
per_page: number,
next_cursor: string | null,
next_page_url: string | null,
prev_cursor: string | null,
prev_page_url: string | null,
},
};
export type CursorPaginatorInterface<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
export type LengthAwarePaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
total: number,
current_page: number,
first_page_url: string,
from: number | null,
last_page: number,
last_page_url: string,
next_page_url: string | null,
path: string,
per_page: number,
prev_page_url: string | null,
to: number | null,
},
};
export type LengthAwarePaginatorInterface<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
}
declare namespace Spatie {
namespace LaravelData {
export type CursorPaginatedDataCollection<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
export type PaginatedDataCollection<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
}
}
