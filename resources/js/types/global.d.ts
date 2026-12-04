export {};

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        // `name` est partagée par les trois hôtes ; `auth` seulement par le back-office (S8,
        // tests/Feature/Shell/SharedPropsTest.php). Le site invité et l'admin ne les lisent jamais.
        sharedPageProps: {
            name: string;
            auth: App.Http.Data.AuthData;
            [key: string]: unknown;
        };
    }
}
