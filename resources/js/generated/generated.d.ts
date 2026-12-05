declare namespace App {
namespace Domains {
namespace Access {
namespace Public {
export type GrantSource = 'manual' | 'invitation';
export type MembershipPreset = 'couple' | 'co_organizer' | 'co_organizer_budget';
export type Permission = 'guests.view' | 'guests.edit' | 'guests.health.view' | 'rsvp.manage' | 'events.manage' | 'site.edit' | 'site.publish' | 'media.manage' | 'planning.view' | 'planning.edit' | 'budget.view' | 'budget.edit' | 'team.manage' | 'wedding.export' | 'wedding.settings';
namespace Data {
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
export type AuditAction = 'grant.added' | 'grant.removed' | 'grant.refused' | 'group.member_added' | 'group.member_refused';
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
namespace Hosts {
export type HostGroup = 'app' | 'admin' | 'guest';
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
