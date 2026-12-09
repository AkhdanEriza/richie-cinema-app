export type UserRole =
    | 'customer'
    | 'validator'
    | 'cinema_admin'
    | 'super_admin';

export type User = {
    name: string;
    role: UserRole;
    email_verified: boolean;
    two_factor_enabled: boolean;
};

export type Auth = {
    user: User | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
