export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    relaties_count?: number;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type CrudResource =
    | 'relaties'
    | 'onderdelen'
    | 'instrumenten'
    | 'instrumentsoorten'
    | 'users';
export type CrudAction = 'view' | 'create' | 'edit' | 'delete';
export type StandalonePermission =
    | 'dashboard.view'
    | 'contact.view'
    | 'relaties.view.all'
    | 'relaties.contact.view'
    | 'ledenverloop.view'
    | 'beheer.manage';
export type Permission = `${CrudResource}.${CrudAction}` | StandalonePermission;
export type Role =
    | 'admin'
    | 'bestuur'
    | 'contactpersoon'
    | 'ledenadministratie'
    | 'minimal';

export type Auth = {
    user: User;
    permissions: Permission[];
    roles: Role[];
    relatie_ids: number[];
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
