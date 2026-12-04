// DTO partagé (S8) : seuls ces champs atteignent le navigateur ; type généré par `composer types`.
export type User = App.Http.Data.UserData;

export type Auth = App.Http.Data.AuthData;

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string | null;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
