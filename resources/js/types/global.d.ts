import { PageProps as InertiaPageProps } from '@inertiajs/core';
import { AxiosInstance } from 'axios';
import { route as ziggyRoute } from 'ziggy-js';
import { PageProps as AppPageProps } from './';

declare global {
    interface Window {
        axios: AxiosInstance;
        /** Electron preload bridge — only present inside the somaXpert desktop shell. */
        somaDesktop?: {
            printWithoutHeaders: () => Promise<void>;
        };
        toast?: {
            success: (message: string) => void;
            error: (message: string) => void;
            info?: (message: string) => void;
        };
        PaystackPop?: {
            setup: (options: Record<string, unknown>) => { openIframe: () => void };
        };
    }

    /* eslint-disable no-var */
    var route: typeof ziggyRoute;
}

declare module '@inertiajs/core' {
    interface PageProps extends InertiaPageProps, AppPageProps {}
}
