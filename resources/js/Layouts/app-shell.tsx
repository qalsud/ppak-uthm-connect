import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, LifeBuoy, LogOut, MessageSquare } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

import GlobalSearch from '@/Components/global-search';
import LanguageSwitcher from '@/Components/language-switcher';
import Logo from '@/Components/logo';
import NotificationBell from '@/Components/notification-bell';
import CentreSwitcher from '@/Components/centre-switcher';
import PwaInstallMenuItem from '@/Components/pwa-install-menu-item';
import PwaInstallPrompt from '@/Components/pwa-install-prompt';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { useI18n } from '@/lib/i18n';
import type { NavItem } from '@/lib/navigation';
import { initials } from '@/lib/utils';
import type { PageProps } from '@/types';

type Props = {
    children: ReactNode;
    nav?: NavItem[];
    bottomNav?: NavItem[];
    title?: string;
};

export default function AppShell({ children, nav = [], bottomNav = [], title }: Props) {
    const { t } = useI18n();
    const page = usePage<PageProps>();
    const user = page.props.auth.user;
    const unreadMessages = (page.props.unreadMessages as number) ?? 0;

    // Teachers reach Messages from the header (it is no longer in the bottom
    // bar); the badge mirrors the unread count.
    const messagesHref = user?.role === 'teacher' ? '/teacher/messages' : null;
    const activeUrl = page.url;

    // Groups carry their links in `children`; flatten for active-state matching.
    const allNav = [...nav.flatMap((item) => item.children ?? [item]), ...bottomNav];
    const matchScore = (href: string) =>
        href && activeUrl === href ? href.length + 1000 : href && activeUrl.startsWith(`${href}/`) ? href.length : -1;
    const activeHref = allNav.reduce(
        (best, item) => (matchScore(item.href) > matchScore(best) ? item.href : best),
        '',
    );

    const activeNav = allNav.find((item) => item.href === activeHref);
    const activeLabel = activeNav ? t(activeNav.label) : null;
    // Prefer the page name over the portal name, so the top bar says
    // "Students" rather than "Admin" on every screen.
    const heading = activeLabel ?? title ?? t('dashboard');
    const pageTitle = activeLabel ?? heading;

    // Collapsible nav groups (e.g. admin → Teacher views). Auto-open the group
    // that contains the current page so the active link is always visible.
    const [openGroups, setOpenGroups] = useState<Record<string, boolean>>({});
    useEffect(() => {
        setOpenGroups((prev) => {
            const next = { ...prev };

            nav.forEach((item) => {
                if (item.children?.some((child) => child.href === activeHref)) {
                    next[item.label] = true;
                }
            });

            return next;
        });
    }, [activeHref, nav]);

    const userInitials = initials(user?.name);

    const handleLogout = () => router.post(route('logout'));

    const isActive = (href: string) => href === activeHref;

    return (
        <div className="min-h-screen bg-background">
            <Head title={pageTitle} />
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground"
            >
                {t('skip_to_content')}
            </a>
            <div className="flex min-h-screen">
                {nav.length > 0 && (
                    <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col bg-sidebar text-sidebar-foreground lg:flex">
                        {/* Brand */}
                        <div className="flex h-16 items-center gap-2.5 border-b border-sidebar-border px-5">
                            <Logo chip className="size-9" />
                            <div className="leading-tight">
                                <p className="text-sm font-bold text-white">PPAK UTHM</p>
                                <p className="text-[11px] text-sidebar-foreground/70">
                                    Connect System
                                </p>
                            </div>
                        </div>

                        {/* Navigation */}
                        <nav
                            aria-label={t('main_navigation')}
                            className="flex-1 space-y-1 overflow-y-auto px-3 py-4"
                        >
                            {nav.map((item) =>
                                item.children ? (
                                    <div key={item.label}>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setOpenGroups((prev) => ({
                                                    ...prev,
                                                    [item.label]: !prev[item.label],
                                                }))
                                            }
                                            className={`group flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors ${
                                                item.children.some((child) => isActive(child.href))
                                                    ? 'text-white'
                                                    : 'text-sidebar-foreground/80 hover:bg-sidebar-accent hover:text-white'
                                            }`}
                                        >
                                            <item.icon className="size-4 shrink-0" />
                                            <span className="flex-1 text-left">{t(item.label)}</span>
                                            <ChevronDown
                                                className={`size-4 shrink-0 transition-transform ${
                                                    openGroups[item.label] ? 'rotate-180' : ''
                                                }`}
                                            />
                                        </button>
                                        {openGroups[item.label] && (
                                            <div className="mt-0.5 space-y-0.5">
                                                {item.children.map((child) => (
                                                    <SidebarLink
                                                        key={child.href}
                                                        item={child}
                                                        active={isActive(child.href)}
                                                        compact
                                                    />
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                ) : (
                                    <SidebarLink
                                        key={item.href}
                                        item={item}
                                        active={isActive(item.href)}
                                        badge={item.label === 'messages' ? unreadMessages : 0}
                                    />
                                ),
                            )}
                        </nav>

                        {/* Support + user */}
                        <div className="space-y-1 border-t border-sidebar-border px-3 py-3">
                            <a
                                href="mailto:ppak@uthm.edu.my"
                                className="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-sidebar-foreground/75 transition-colors hover:bg-sidebar-accent hover:text-white"
                            >
                                <LifeBuoy className="size-4 shrink-0" />
                                {t('support')}
                            </a>
                            <p className="truncate px-3 pt-1 text-[11px] text-sidebar-foreground/70">
                                {user?.email}
                            </p>
                        </div>
                    </aside>
                )}

                <div className="flex min-w-0 flex-1 flex-col lg:pl-64">
                    {/* Top bar */}
                    <header className="sticky top-0 z-30 border-b bg-card">
                        <div className="flex h-16 items-center justify-between gap-3 px-4 sm:px-6">
                            <div className="flex min-w-0 items-center gap-3">
                                {nav.length > 0 && (
                                    <Link href="/" className="lg:hidden">
                                        <Logo chip className="size-8" />
                                    </Link>
                                )}
                                <p className="hidden truncate text-lg font-semibold text-foreground lg:block">
                                    {heading}
                                </p>
                            </div>

                            <div className="flex items-center gap-1.5">
                                <div className="hidden sm:block">
                                    <CentreSwitcher />
                                </div>
                                <GlobalSearch />
                                {messagesHref && (
                                    <Button
                                        asChild
                                        variant="ghost"
                                        size="icon"
                                        className="relative"
                                    >
                                        <Link href={messagesHref} aria-label={t('messages')}>
                                            <MessageSquare className="size-5" aria-hidden="true" />
                                            {unreadMessages > 0 && (
                                                <span className="absolute right-1 top-1 flex size-4 items-center justify-center rounded-full bg-red-500 text-[10px] font-bold text-white">
                                                    {unreadMessages > 9 ? '9+' : unreadMessages}
                                                </span>
                                            )}
                                        </Link>
                                    </Button>
                                )}
                                <NotificationBell />
                                <div className="hidden lg:block">
                                    <LanguageSwitcher />
                                </div>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="ghost" className="gap-2 pl-1.5 pr-3">
                                            <Avatar className="size-8">
                                                <AvatarFallback className="bg-accent text-xs font-semibold text-accent-foreground">
                                                    {userInitials}
                                                </AvatarFallback>
                                            </Avatar>
                                            <span className="hidden text-sm font-medium sm:block">
                                                {user?.name}
                                            </span>
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-56">
                                        <DropdownMenuLabel>
                                            <p className="text-sm font-semibold">{user?.name}</p>
                                            <p className="text-xs font-normal text-muted-foreground">
                                                {user?.email}
                                            </p>
                                        </DropdownMenuLabel>
                                        <DropdownMenuSeparator />
                                        <div className="py-1 pl-1 lg:hidden">
                                            <LanguageSwitcher />
                                        </div>
                                        <PwaInstallMenuItem />
                                        <DropdownMenuItem onClick={handleLogout}>
                                            <LogOut className="size-4" />
                                            {t('logout')}
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>

                        {nav.length > 0 && bottomNav.length === 0 && (
                            <nav className="flex gap-2 overflow-x-auto px-4 pb-2 lg:hidden">
                                {nav.map((item) => (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className={`shrink-0 rounded-full px-3 py-1.5 text-sm ${
                                            isActive(item.href)
                                                ? 'bg-sidebar text-white'
                                                : 'bg-muted text-muted-foreground'
                                        }`}
                                    >
                                        {t(item.label)}
                                    </Link>
                                ))}
                            </nav>
                        )}
                    </header>

                    <main
                        id="main-content"
                        tabIndex={-1}
                        className={`flex-1 px-4 pb-6 pt-6 sm:px-6 lg:px-8 ${
                            bottomNav.length > 0
                                ? 'pb-[calc(7rem+env(safe-area-inset-bottom,0px))] lg:pb-6'
                                : ''
                        }`}
                    >
                        {children}
                    </main>
                </div>
            </div>

            {/* Mobile bottom tab bar — floating pill */}
            {bottomNav.length > 0 && (
                <nav
                    aria-label={t('main_navigation')}
                    className="fixed inset-x-0 bottom-0 z-40 px-4 pb-[calc(env(safe-area-inset-bottom,0px)+0.75rem)] lg:hidden"
                >
                    <div className="mx-auto flex max-w-md items-center gap-1 rounded-full border border-border/60 bg-card/95 p-1.5 shadow-lg shadow-black/10 backdrop-blur">
                        {bottomNav.map((item) => {
                            const Icon = item.icon;
                            const active = isActive(item.href);

                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    className={`relative flex flex-1 flex-col items-center gap-0.5 rounded-full px-1 py-2 text-[10px] font-medium transition-colors ${
                                        active
                                            ? 'bg-primary/10 text-primary'
                                            : 'text-muted-foreground hover:bg-muted'
                                    }`}
                                >
                                    <span className="relative">
                                        <Icon className="size-5" />
                                        {item.label === 'messages' && unreadMessages > 0 && (
                                            <span className="absolute -right-2 -top-1 flex size-4 items-center justify-center rounded-full bg-red-500 text-[9px] font-bold text-white">
                                                {unreadMessages > 9 ? '9+' : unreadMessages}
                                            </span>
                                        )}
                                    </span>
                                    <span className="truncate">{t(item.shortLabel ?? item.label)}</span>
                                </Link>
                            );
                        })}
                    </div>
                </nav>
            )}

            <PwaInstallPrompt />
        </div>
    );
}

function SidebarLink({
    item,
    active,
    badge = 0,
    compact = false,
}: {
    item: NavItem;
    active: boolean;
    badge?: number;
    /** Nested link inside a collapsed group — smaller and indented. */
    compact?: boolean;
}) {
    const { t } = useI18n();
    const Icon = item.icon;

    return (
        <Link
            href={item.href}
            className={`group flex items-center gap-3 rounded-lg font-medium transition-colors ${
                compact ? 'py-2 pl-8 pr-3 text-[13px]' : 'px-3 py-2.5 text-sm'
            } ${
                active
                    ? 'bg-sidebar-primary text-sidebar-primary-foreground shadow-sm'
                    : 'text-sidebar-foreground/80 hover:bg-sidebar-accent hover:text-white'
            }`}
        >
            <Icon className={compact ? 'size-3.5 shrink-0' : 'size-4 shrink-0'} />
            <span className="flex-1">{t(item.label)}</span>
            {badge > 0 && (
                <span className="rounded-full bg-red-500 px-1.5 text-[10px] font-bold text-white">
                    {badge > 9 ? '9+' : badge}
                </span>
            )}
        </Link>
    );
}