import { ShellLayout } from '@/shell/shell-layout';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return <ShellLayout breadcrumbs={breadcrumbs}>{children}</ShellLayout>;
}
