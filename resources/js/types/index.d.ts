export interface User {
    id: number;
    first_name: string;
    last_name: string;
    other_names?: string;
    title?: string;
    staff_no: string | null;
    role: string;
    department: string | null;
    email: string;
    email_verified_at?: string;
    sex?: string;
    phone?: string;
    address?: string;
    city?: string;
    state?: string;
    nationality?: string;
    marital_status?: string;
    employment_type?: string;
    position?: string;
    signature_path?: string;
    birth_date?: string;
    hired_date?: string;
    bank_name?: string;
    account_number?: string;
    permissions?: string[];
    /** Set by HandleInertiaRequests for lab-admin seats. */
    is_lab_admin?: boolean;
    is_active: boolean;
    is_super_admin: boolean;
    lab_id: number | null;
    lab?: {
        id: number;
        name: string;
        address?: string | null;
        phone?: string | null;
        currency: string | null;
        logo_url: string | null;
        subscription_status: 'pending' | 'active' | 'expired';
        expires_at: string | null;
        /** When true, amendment reason is required and Amended banners show on reports. */
        show_amended_indicator?: boolean;
    };
    labs?: Array<{
        id: number;
        name: string;
        pivot: {
            is_active: boolean;
        }
    }>;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
    };
    flash: {
        success: string | null;
        error: string | null;
        message: string | null;
        status: string | null;
    };
    /** True inside Electron / somaXpert desktop shell. */
    is_native?: boolean;
    app_version?: string;
    is_syncing?: boolean;
    last_sync_time?: string | null;
};
