export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    is_admin: boolean;
    approved_at: string | null;
    needs_approval: boolean;
    two_factor_enabled?: boolean;
    /** That of the panel. Null is that of the browser. */
    language?: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type Token = {
    id: number;
    name: string;
    scope: string;
    lastUsedAt: string | null;
    expiresAt: string | null;
    expired: boolean;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
