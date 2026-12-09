import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';

export type AppProps = {
    name: string;
    demo_mode: boolean;
    payment_simulation: boolean;
    locale: string;
};

export type FlashProps = {
    success: string | null;
    error: string | null;
    info: string | null;
    conflicts: string[];
};

declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            flash: FlashProps;
            app: AppProps;
            server_now: string;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
