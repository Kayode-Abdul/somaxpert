import ApplicationLogo from '@/Components/ApplicationLogo';
import Dropdown from '@/Components/Dropdown';
import NavLink from '@/Components/NavLink';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink';
import { Head, Link, usePage, router } from '@inertiajs/react';
import { PropsWithChildren, ReactNode, useEffect, useState } from 'react';
import { Building2, ChevronDown, Moon, Sun, RefreshCw, Cloud, ArrowUp } from 'lucide-react';
import Toast from '@/Components/Toast';
import { hasPermission } from '@/Utils/permissions';

export default function Authenticated({
    header,
    children,
}: PropsWithChildren<{ header?: ReactNode }>) {
    const { auth, flash = {}, is_syncing, last_sync_time, is_native } = usePage<any>().props;
    const isDesktopApp = Boolean(is_native) || (typeof window !== 'undefined' && /Electron|somaXpert/i.test(navigator.userAgent));
    const user = auth?.user || {};
    const [syncTriggering, setSyncTriggering] = useState(false);
    const [currentSyncing, setCurrentSyncing] = useState(Boolean(is_syncing));
    const [currentLastSync, setCurrentLastSync] = useState(last_sync_time);
    const [syncProgress, setSyncProgress] = useState<{
        phase?: string;
        message?: string;
        percent?: number;
        table_label?: string;
        batch?: number;
        tables_done?: number;
        tables_total?: number;
        records_in_batch?: number;
        records_pulled?: number;
        is_initial?: boolean;
    } | null>(null);

    useEffect(() => {
        setCurrentSyncing(Boolean(is_syncing));
    }, [is_syncing]);

    useEffect(() => {
        if (last_sync_time) {
            setCurrentLastSync(last_sync_time);
        }
    }, [last_sync_time]);

    const isSyncingActive = currentSyncing || syncTriggering;
    const displayLastSync = currentLastSync || last_sync_time;
    const progressPercent = Math.max(0, Math.min(100, Number(syncProgress?.percent ?? 0)));
    const progressDetail = syncProgress?.table_label
        ? `${syncProgress.table_label}${syncProgress.batch ? ` · batch ${syncProgress.batch}` : ''}${syncProgress.records_in_batch ? ` · ${syncProgress.records_in_batch} this batch` : ''
        }${syncProgress.records_pulled
            ? ` · ${Number(syncProgress.records_pulled).toLocaleString()} pulled`
            : ''
        }${syncProgress.tables_total
            ? ` · tables ${syncProgress.tables_done ?? 0}/${syncProgress.tables_total}`
            : ''
        }`
        : null;

    const triggerSync = () => {
        if (!isDesktopApp || isSyncingActive) return;
        setSyncTriggering(true);
        setCurrentSyncing(true);
        setSyncProgress((prev) =>
            prev && Number(prev.percent ?? 0) > 0
                ? prev
                : {
                    phase: 'starting',
                    message: 'Starting synchronization…',
                    percent: 1,
                }
        );
        router.post(route('sync.trigger'), {}, {
            preserveScroll: true,
            onFinish: () => setSyncTriggering(false),
        });
    };

    // Check /sync/status immediately on desktop mount so an initial sync kicked off
    // by first-time login shows live progress and refreshes the dashboard when done.
    useEffect(() => {
        if (!isDesktopApp) return;
        let cancelled = false;
        (async () => {
            try {
                const res = await fetch(route('sync.status'));
                if (!res.ok || cancelled) return;
                const data = await res.json();
                if (data.progress) {
                    setSyncProgress(data.progress);
                }
                if (data.last_sync_time) {
                    setCurrentLastSync(data.last_sync_time);
                }
                if (data.is_syncing) {
                    setCurrentSyncing(true);
                }
            } catch (e) {
                // Ignore transient errors on initial status check
            }
        })();
        return () => {
            cancelled = true;
        };
    }, [isDesktopApp]);

    // Poll lightweight /sync/status endpoint only on Desktop Client
    useEffect(() => {
        if (!isDesktopApp) return;
        let interval: ReturnType<typeof setInterval> | undefined;
        if (currentSyncing) {
            interval = setInterval(async () => {
                try {
                    const res = await fetch(route('sync.status'));
                    if (res.ok) {
                        const data = await res.json();
                        if (data.progress) {
                            setSyncProgress(data.progress);
                        }
                        if (!data.is_syncing) {
                            setCurrentSyncing(false);
                            setSyncProgress(null);
                            if (data.last_sync_time) {
                                setCurrentLastSync(data.last_sync_time);
                            }
                            if (data.progress?.phase === 'error') {
                                setToast({
                                    message: data.progress.message || 'Sync could not finish. Will retry automatically.',
                                    type: 'error',
                                });
                            } else if (data.progress?.phase === 'complete' || data.last_sync_time) {
                                const pulled = Number(data.progress?.records_pulled ?? 0);
                                setToast({
                                    message: pulled > 0
                                        ? `Sync completed! ${pulled.toLocaleString()} record(s) updated.`
                                        : 'Sync completed! All laboratory records and files are up to date.',
                                    type: 'success',
                                });
                                // Only reload page data when records actually changed (avoids needless reloads on idle syncs)
                                if (pulled > 0 || data.progress?.is_initial) {
                                    router.reload({ preserveState: true } as any);
                                }
                            }
                        }
                    }
                } catch (e) {
                    // Ignore transient network errors during background status poll
                }
            }, 3000);
        }
        return () => {
            if (interval !== undefined) clearInterval(interval);
        };
    }, [currentSyncing, isDesktopApp]);

    const [showingNavigationDropdown, setShowingNavigationDropdown] =
        useState(false);

    const [toast, setToast] = useState<{ message: string | null; type: 'success' | 'error' | 'info' }>({
        message: null,
        type: 'success',
    });

    const [theme, setTheme] = useState(
        typeof window !== 'undefined' && localStorage.theme === 'dark' ? 'dark' : 'light'
    );

    const [showScrollTop, setShowScrollTop] = useState(false);

    useEffect(() => {
        const handleScroll = () => {
            setShowScrollTop(window.scrollY > 150);
        };
        window.addEventListener('scroll', handleScroll);
        return () => window.removeEventListener('scroll', handleScroll);
    }, []);

    const scrollToTop = () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const toggleTheme = () => {
        const newTheme = theme === 'dark' ? 'light' : 'dark';
        setTheme(newTheme);
        localStorage.setItem('theme', newTheme);
        if (newTheme === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    };

    useEffect(() => {
        if (!flash) return;
        if (flash.success) {
            setToast({ message: flash.success, type: 'success' });
        } else if (flash.error) {
            setToast({ message: flash.error, type: 'error' });
        } else if (flash.message) {
            setToast({ message: flash.message, type: 'info' });
        } else if (flash.status) {
            setToast({ message: flash.status, type: 'success' });
        }
    }, [flash]);

    // Expose toast globally
    useEffect(() => {
        (window as any).toast = {
            success: (msg: string) => setToast({ message: msg, type: 'success' }),
            error: (msg: string) => setToast({ message: msg, type: 'error' }),
            info: (msg: string) => setToast({ message: msg, type: 'info' }),
        };
    }, []);

    return (
        <>
            <Head>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <div className="min-h-screen bg-gray-100 dark:bg-gray-900 print:min-h-0 print:bg-white dark:print:bg-white">
                <a
                    href="#main-content"
                    className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-[100] focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-gray-900 focus:shadow-lg focus:outline-none focus:ring-2 focus:ring-brand-500 dark:focus:bg-gray-800 dark:focus:text-gray-100"
                >
                    Skip to main content
                </a>
                {isDesktopApp && isSyncingActive && (
                    <div className="fixed top-4 left-1/2 -translate-x-1/2 z-[100] w-[min(92vw,28rem)] print:hidden" role="status" aria-live="polite">
                        <div className="relative overflow-hidden rounded-2xl border border-blue-400/30 bg-gradient-to-r from-blue-600 to-cyan-600 px-4 py-3 text-white shadow-[0_8px_30px_rgb(0,0,0,0.2)]">
                            <div className="absolute inset-0 -translate-x-full animate-[shimmer_2s_infinite] bg-gradient-to-r from-transparent via-white/20 to-transparent" />
                            <div className="relative z-10 flex items-start gap-3">
                                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/20">
                                    <RefreshCw className="h-4 w-4 animate-spin text-white" />
                                </div>
                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="text-sm font-extrabold uppercase tracking-wide">
                                            {syncProgress?.is_initial ? 'Initial Sync' : 'Sync in Progress'}
                                        </span>
                                        <span className="text-xs font-bold tabular-nums text-blue-50">
                                            {progressPercent}%
                                        </span>
                                    </div>
                                    <p className="mt-0.5 text-[11px] font-medium text-blue-100">
                                        {syncProgress?.message
                                            || 'Downloading your lab data from the cloud…'}
                                    </p>
                                    {progressDetail && (
                                        <p className="mt-0.5 truncate text-[10px] text-blue-50/90">
                                            {progressDetail}
                                        </p>
                                    )}
                                    <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-white/20">
                                        <div
                                            className="h-full rounded-full bg-white transition-all duration-500 ease-out"
                                            style={{ width: `${progressPercent || 5}%` }}
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
                <style>{`
                @keyframes shimmer {
                    100% { transform: translateX(100%); }
                }
            `}</style>

                <nav
                    className="sticky top-0 z-40 border-b border-gray-100 bg-white/95 backdrop-blur-md dark:border-gray-700 dark:bg-gray-800/95 transition-all shadow-sm print:hidden"
                    aria-label="Primary"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="flex h-16 justify-between">
                            <div className="flex items-center">
                                <div className="flex shrink-0 items-center gap-3">
                                    <Link
                                        href="/"
                                        aria-label={user.lab?.name ? `Home - ${user.lab.name}` : 'Home'}
                                        title={user.lab?.name || undefined}
                                    >
                                        {user.lab?.logo_url ? (
                                            <img src={user.lab.logo_url} alt={user.lab.name || 'Laboratory logo'} className="block h-8 max-w-[8rem] w-auto object-contain" />
                                        ) : (
                                            <ApplicationLogo className="block h-8 w-auto" />
                                        )}
                                    </Link>

                                    {/* Multi-lab switcher only. Hide single-lab name when logo is present. */}
                                    <div className="hidden sm:flex items-center min-w-0">
                                        {Array.isArray(user.labs) && user.labs.length > 1 ? (
                                            <Dropdown>
                                                <Dropdown.Trigger>
                                                    <button
                                                        type="button"
                                                        className="flex max-w-[9rem] items-center gap-1 px-2.5 py-1 text-sm font-bold text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-700 rounded-lg border border-gray-200 dark:border-gray-600 hover:border-brand-500 transition-colors uppercase tracking-tight"
                                                        title={user.lab?.name || 'Select Laboratory'}
                                                    >
                                                        <span className="truncate">
                                                            {user.lab?.name || 'Select Laboratory'}
                                                        </span>
                                                        <ChevronDown className="w-4 h-4 shrink-0 text-gray-400" />
                                                    </button>
                                                </Dropdown.Trigger>
                                                <Dropdown.Content align="left" width="60">
                                                    <div className="p-2 text-xs font-semibold text-gray-400 uppercase">
                                                        Your Laboratories
                                                    </div>
                                                    {user.labs.map((lab: any) => (
                                                        <Dropdown.Link
                                                            key={lab.id}
                                                            href={route('lab.switch', lab.id)}
                                                            method="post"
                                                            as="button"
                                                            className={`flex w-full items-center gap-2 text-left ${lab.id === user.lab_id ? 'bg-gray-100 dark:bg-gray-700 font-bold' : ''}`}
                                                        >
                                                            <Building2 className={`w-4 h-4 shrink-0 ${lab.id === user.lab_id ? 'text-brand-500' : 'text-gray-400'}`} />
                                                            <span className="truncate">{lab.name}</span>
                                                        </Dropdown.Link>
                                                    ))}
                                                </Dropdown.Content>
                                            </Dropdown>
                                        ) : (!user.lab?.logo_url && user.lab?.name) ? (
                                            <span
                                                className="ml-1 max-w-[9rem] truncate text-gray-800 dark:text-gray-200 font-bold uppercase tracking-tight"
                                                title={user.lab.name}
                                            >
                                                {user.lab.name}
                                            </span>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="hidden space-x-6 sm:-my-px sm:ms-8 sm:flex items-center">
                                    <NavLink
                                        href={route('dashboard')}
                                        active={route().current('dashboard')}
                                    >
                                        Dashboard
                                    </NavLink>

                                    {/* Tests Dropdown */}
                                    <Dropdown>
                                        <Dropdown.Trigger>
                                            <button className={`inline-flex items-center px-1 pt-1 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none ${route().current('appointments.*') ||
                                                route().current('test-orders.*') ||
                                                route().current('test-results.*') ||
                                                route().current('diagnostic-studies.*') ||
                                                route().current('samples.*') ||
                                                route().current('qc.*') ||
                                                route().current('instruments.*') ||
                                                route().current('test-categories.*') ||
                                                route().current('tests.*')
                                                ? 'border-b-2 border-brand-400 text-gray-900 dark:text-gray-100'
                                                : 'border-b-2 border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:border-gray-700 dark:hover:text-gray-300'
                                                }`}>
                                                Tests
                                                <ChevronDown className="ml-1 h-4 w-4" />
                                            </button>
                                        </Dropdown.Trigger>
                                        <Dropdown.Content align="left" width="56">
                                            <div className="p-2 text-xs font-semibold text-gray-400 uppercase">
                                                Workflow
                                            </div>
                                            <Dropdown.Link href={route('appointments.index')}>
                                                Appointments
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('test-orders.index')}>
                                                Orders
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('test-results.index')}>
                                                Results
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('diagnostic-studies.worklist')}>
                                                Modality Worklist
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('diagnostic-studies.index')}>
                                                Imaging / ECG Studies
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('patients.index')}>
                                                Patients
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('samples.index')}>
                                                Samples
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('qc.index')}>
                                                Quality Control
                                            </Dropdown.Link>
                                            <Dropdown.Link href={route('instruments.inbox')}>
                                                Instrument Inbox
                                            </Dropdown.Link>
                                            {hasPermission(user, 'catalog.manage') && (
                                                <>
                                                    <div className="border-t border-gray-100 dark:border-gray-700 my-1" />
                                                    <div className="p-2 text-xs font-semibold text-gray-400 uppercase">
                                                        Configuration
                                                    </div>
                                                    <Dropdown.Link href={route('test-categories.index')}>
                                                        Test Categories
                                                    </Dropdown.Link>
                                                    <Dropdown.Link href={route('tests.index')}>
                                                        Test Catalog
                                                    </Dropdown.Link>
                                                    <Dropdown.Link href={route('lab-packages.index')}>
                                                        Lab Packages
                                                    </Dropdown.Link>
                                                    <Dropdown.Link href={route('sensitivities.index')}>
                                                        Sensitivities
                                                    </Dropdown.Link>
                                                    <Dropdown.Link href={route('culture-isolates.index')}>
                                                        Culture Isolates
                                                    </Dropdown.Link>
                                                </>
                                            )}
                                        </Dropdown.Content>
                                    </Dropdown>

                                    {hasPermission(user, 'billing.manage') && (
                                        <NavLink
                                            href={route('payments.index')}
                                            active={route().current('payments.*')}
                                        >
                                            Billing
                                        </NavLink>
                                    )}
                                    {hasPermission(user, 'accounting.view') && (
                                        <NavLink
                                            href={route('accounting.index')}
                                            active={route().current('accounting.*')}
                                        >
                                            Accounting
                                        </NavLink>
                                    )}
                                    {hasPermission(user, 'expenses.manage') && (
                                        <NavLink
                                            href={route('expenses.index')}
                                            active={route().current('expenses.*')}
                                        >
                                            Expenses
                                        </NavLink>
                                    )}
                                    {(hasPermission(user, 'referrals.manage') || hasPermission(user, 'hmos.manage')) && (
                                        <>
                                            <Dropdown>
                                                <Dropdown.Trigger>
                                                    <button className={`inline-flex items-center px-1 pt-1 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none ${route().current('hospitals.*') ||
                                                        route().current('doctors.*') ||
                                                        route().current('hmos.*') ||
                                                        route().current('patient-classifications.*')
                                                        ? 'border-b-2 border-brand-400 text-gray-900 dark:text-gray-100'
                                                        : 'border-b-2 border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:border-gray-700 dark:hover:text-gray-300'
                                                        }`}>
                                                        Referrals & HMOs
                                                        <ChevronDown className="ml-1 h-4 w-4" />
                                                    </button>
                                                </Dropdown.Trigger>
                                                <Dropdown.Content align="left" width="56">
                                                    <div className="p-2 text-xs font-semibold text-gray-400 uppercase">
                                                        Entities
                                                    </div>
                                                    {hasPermission(user, 'referrals.manage') && (
                                                        <>
                                                            <Dropdown.Link href={route('hospitals.index')}>
                                                                Hospitals
                                                            </Dropdown.Link>
                                                            <Dropdown.Link href={route('doctors.index')}>
                                                                Doctors
                                                            </Dropdown.Link>
                                                        </>
                                                    )}
                                                    {hasPermission(user, 'hmos.manage') && (
                                                        <Dropdown.Link href={route('hmos.index')}>
                                                            HMOs
                                                        </Dropdown.Link>
                                                    )}
                                                    {hasPermission(user, 'referrals.manage') && (
                                                        <>
                                                            <div className="border-t border-gray-100 dark:border-gray-700 my-1" />
                                                            <div className="p-2 text-xs font-semibold text-gray-400 uppercase">
                                                                Settings
                                                            </div>
                                                            <Dropdown.Link href={route('patient-classifications.index')}>
                                                                Patient Classifications
                                                            </Dropdown.Link>
                                                        </>
                                                    )}
                                                </Dropdown.Content>
                                            </Dropdown>
                                        </>
                                    )}

                                    {hasPermission(user, 'staff.manage') && (
                                        <NavLink
                                            href={route('staff.index')}
                                            active={route().current('staff.*')}
                                        >
                                            Staff
                                        </NavLink>
                                    )}

                                    {hasPermission(user, 'audit.view') && (
                                        <NavLink
                                            href={route('audit-logs.index')}
                                            active={route().current('audit-logs.*')}
                                        >
                                            Audit Logs
                                        </NavLink>
                                    )}

                                    {hasPermission(user, 'lab.settings') && (
                                        <NavLink
                                            href={route('diagnostic-resources.index')}
                                            active={route().current('diagnostic-resources.*')}
                                        >
                                            Rooms / Machines
                                        </NavLink>
                                    )}
                                    {hasPermission(user, 'lab.settings') && (
                                        <NavLink
                                            href={route('lab.settings.edit')}
                                            active={route().current('lab.settings.*')}
                                        >
                                            Lab settings
                                        </NavLink>
                                    )}

                                    {user.is_super_admin && (
                                        <>
                                            <NavLink
                                                href={route('super-admin.labs.index')}
                                                active={route().current('super-admin.labs.*')}
                                            >
                                                Manage Labs
                                            </NavLink>
                                            <NavLink
                                                href={route('super-admin.access-keys.index')}
                                                active={route().current('super-admin.access-keys.*')}
                                            >
                                                Access Keys
                                            </NavLink>
                                            <NavLink
                                                href={route('super-admin.settings.index')}
                                                active={route().current('super-admin.settings.*')}
                                            >
                                                System Settings
                                            </NavLink>
                                        </>
                                    )}
                                </div>
                            </div>

                            <div className="hidden sm:ms-6 sm:flex sm:items-center gap-3 shrink-0">
                                {/* Cloud Sync Button & Status - Desktop App Only */}
                                {isDesktopApp && (
                                    <button
                                        type="button"
                                        onClick={triggerSync}
                                        disabled={isSyncingActive}
                                        className={`inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-medium transition-all ${isSyncingActive
                                            ? 'bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-900/40 dark:text-blue-300 dark:border-blue-700 animate-pulse cursor-wait'
                                            : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/50 dark:text-emerald-300 dark:border-emerald-800 shadow-xs'
                                            }`}
                                        title={
                                            displayLastSync
                                                ? `Last synced with cloud: ${displayLastSync}. Click to sync now.`
                                                : 'Click to synchronize lab data with the cloud'
                                        }
                                    >
                                        <Cloud className={`w-3.5 h-3.5 ${isSyncingActive ? 'text-blue-600 dark:text-blue-400' : 'text-emerald-600 dark:text-emerald-400'}`} />
                                        <span className="font-semibold">
                                            {isSyncingActive
                                                ? 'Syncing...'
                                                : displayLastSync
                                                    ? `Synced ${new Date(displayLastSync).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
                                                    : 'Cloud Sync'}
                                        </span>
                                        <RefreshCw className={`w-3 h-3 ${isSyncingActive ? 'animate-spin text-blue-600 dark:text-blue-400' : 'opacity-70 group-hover:opacity-100'}`} />
                                    </button>
                                )}

                                <div className="relative ms-1">
                                    <Dropdown>
                                        <Dropdown.Trigger>
                                            <span className="inline-flex rounded-md">
                                                <button
                                                    type="button"
                                                    className="inline-flex items-center rounded-md border border-transparent bg-white px-3 py-2 text-sm font-medium leading-4 text-gray-500 transition duration-150 ease-in-out hover:text-gray-700 focus:outline-none dark:bg-gray-800 dark:text-gray-400 dark:hover:text-gray-300"
                                                >
                                                    {user.first_name || 'User'} {user.last_name || ''}

                                                    <svg
                                                        className="-me-0.5 ms-2 h-4 w-4"
                                                        xmlns="http://www.w3.org/2000/svg"
                                                        viewBox="0 0 20 20"
                                                        fill="currentColor"
                                                    >
                                                        <path
                                                            fillRule="evenodd"
                                                            d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                            clipRule="evenodd"
                                                        />
                                                    </svg>
                                                </button>
                                            </span>
                                        </Dropdown.Trigger>

                                        <Dropdown.Content>
                                            <Dropdown.Link
                                                href={route('profile.edit')}
                                            >
                                                Profile
                                            </Dropdown.Link>
                                            <Dropdown.Link
                                                href={route('logout')}
                                                method="post"
                                                as="button"
                                            >
                                                Log Out
                                            </Dropdown.Link>
                                        </Dropdown.Content>
                                    </Dropdown>
                                </div>
                            </div>

                            <div className="-me-2 flex items-center sm:hidden">
                                <button
                                    onClick={() =>
                                        setShowingNavigationDropdown(
                                            (previousState) => !previousState,
                                        )
                                    }
                                    className="inline-flex items-center justify-center rounded-md p-2 text-gray-400 transition duration-150 ease-in-out hover:bg-gray-100 hover:text-gray-500 focus:bg-gray-100 focus:text-gray-500 focus:outline-none dark:text-gray-500 dark:hover:bg-gray-900 dark:hover:text-gray-400 dark:focus:bg-gray-900 dark:focus:text-gray-400"
                                >
                                    <svg
                                        className="h-6 w-6"
                                        stroke="currentColor"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            className={
                                                !showingNavigationDropdown
                                                    ? 'inline-flex'
                                                    : 'hidden'
                                            }
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            strokeWidth="2"
                                            d="M4 6h16M4 12h16M4 18h16"
                                        />
                                        <path
                                            className={
                                                showingNavigationDropdown
                                                    ? 'inline-flex'
                                                    : 'hidden'
                                            }
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            strokeWidth="2"
                                            d="M6 18L18 6M6 6l12 12"
                                        />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        className={
                            (showingNavigationDropdown ? 'block' : 'hidden') +
                            ' sm:hidden'
                        }
                    >
                        <div className="space-y-1 pb-3 pt-2">
                            <ResponsiveNavLink href={route('dashboard')} active={route().current('dashboard')}>
                                Dashboard
                            </ResponsiveNavLink>
                            <ResponsiveNavLink href={route('appointments.index')} active={route().current('appointments.*')}>
                                Appointments
                            </ResponsiveNavLink>
                            <ResponsiveNavLink href={route('test-orders.index')} active={route().current('test-orders.*')}>
                                Orders
                            </ResponsiveNavLink>
                            <ResponsiveNavLink href={route('test-results.index')} active={route().current('test-results.*')}>
                                Results
                            </ResponsiveNavLink>
                            <ResponsiveNavLink href={route('patients.index')} active={route().current('patients.*')}>
                                Patients
                            </ResponsiveNavLink>
                            <ResponsiveNavLink href={route('samples.index')} active={route().current('samples.*')}>
                                Samples
                            </ResponsiveNavLink>
                            <ResponsiveNavLink href={route('qc.index')} active={route().current('qc.*')}>
                                Quality Control
                            </ResponsiveNavLink>
                            <ResponsiveNavLink href={route('instruments.inbox')} active={route().current('instruments.*')}>
                                Instrument Inbox
                            </ResponsiveNavLink>
                            {hasPermission(user, 'billing.manage') && (
                                <ResponsiveNavLink href={route('payments.index')} active={route().current('payments.*')}>
                                    Billing
                                </ResponsiveNavLink>
                            )}
                            {hasPermission(user, 'accounting.view') && (
                                <ResponsiveNavLink href={route('accounting.index')} active={route().current('accounting.*')}>
                                    Accounting
                                </ResponsiveNavLink>
                            )}
                            {hasPermission(user, 'expenses.manage') && (
                                <ResponsiveNavLink href={route('expenses.index')} active={route().current('expenses.*')}>
                                    Expenses
                                </ResponsiveNavLink>
                            )}

                            {(hasPermission(user, 'referrals.manage') || hasPermission(user, 'hmos.manage')) && (
                                <>
                                    <div className="pt-4 pb-1 border-t border-gray-200 dark:border-gray-600">
                                        <div className="px-4 text-xs font-semibold text-gray-400 uppercase">Management</div>
                                    </div>
                                    {hasPermission(user, 'referrals.manage') && (
                                        <>
                                            <ResponsiveNavLink href={route('hospitals.index')} active={route().current('hospitals.*')}>Hospitals</ResponsiveNavLink>
                                            <ResponsiveNavLink href={route('doctors.index')} active={route().current('doctors.*')}>Doctors</ResponsiveNavLink>
                                        </>
                                    )}
                                    {hasPermission(user, 'hmos.manage') && (
                                        <ResponsiveNavLink href={route('hmos.index')} active={route().current('hmos.*')}>HMOs</ResponsiveNavLink>
                                    )}
                                    {hasPermission(user, 'referrals.manage') && (
                                        <ResponsiveNavLink href={route('patient-classifications.index')} active={route().current('patient-classifications.*')}>Classifications</ResponsiveNavLink>
                                    )}
                                </>
                            )}

                            {hasPermission(user, 'catalog.manage') && (
                                <>
                                    <div className="pt-4 pb-1 border-t border-gray-200 dark:border-gray-600">
                                        <div className="px-4 text-xs font-semibold text-gray-400 uppercase">Configuration</div>
                                    </div>
                                    <ResponsiveNavLink href={route('test-categories.index')} active={route().current('test-categories.*')}>Test Categories</ResponsiveNavLink>
                                    <ResponsiveNavLink href={route('tests.index')} active={route().current('tests.*')}>Test Catalog</ResponsiveNavLink>
                                    <ResponsiveNavLink href={route('lab-packages.index')} active={route().current('lab-packages.*')}>Lab Packages</ResponsiveNavLink>
                                    <ResponsiveNavLink href={route('sensitivities.index')} active={route().current('sensitivities.*')}>Sensitivities</ResponsiveNavLink>
                                    <ResponsiveNavLink href={route('culture-isolates.index')} active={route().current('culture-isolates.*')}>Culture Isolates</ResponsiveNavLink>
                                </>
                            )}

                            {hasPermission(user, 'staff.manage') && (
                                <ResponsiveNavLink href={route('staff.index')} active={route().current('staff.*')}>Staff</ResponsiveNavLink>
                            )}

                            {hasPermission(user, 'audit.view') && (
                                <ResponsiveNavLink href={route('audit-logs.index')} active={route().current('audit-logs.*')}>Audit Logs</ResponsiveNavLink>
                            )}

                            {hasPermission(user, 'lab.settings') && (
                                <ResponsiveNavLink href={route('diagnostic-resources.index')} active={route().current('diagnostic-resources.*')}>Rooms / Machines</ResponsiveNavLink>
                            )}
                            {hasPermission(user, 'lab.settings') && (
                                <ResponsiveNavLink href={route('lab.settings.edit')} active={route().current('lab.settings.*')}>Lab Settings</ResponsiveNavLink>
                            )}

                            {user.is_super_admin && (
                                <>
                                    <div className="pt-4 pb-1 border-t border-gray-200 dark:border-gray-600">
                                        <div className="px-4 text-xs font-semibold text-gray-400 uppercase">Super Admin</div>
                                    </div>
                                    <ResponsiveNavLink href={route('super-admin.labs.index')} active={route().current('super-admin.labs.*')}>Manage Labs</ResponsiveNavLink>
                                    <ResponsiveNavLink href={route('super-admin.access-keys.index')} active={route().current('super-admin.access-keys.*')}>Access Keys</ResponsiveNavLink>
                                    <ResponsiveNavLink href={route('super-admin.settings.index')} active={route().current('super-admin.settings.*')}>System Settings</ResponsiveNavLink>
                                </>
                            )}
                        </div>

                        <div className="border-t border-gray-200 pb-1 pt-4 dark:border-gray-600">
                            <div className="px-4 flex items-center justify-between mb-3">
                                <div>
                                    <div className="text-base font-medium text-gray-800 dark:text-gray-200">
                                        {user.first_name || 'User'} {user.last_name || ''}
                                    </div>
                                    <div className="text-sm font-medium text-gray-500">
                                        {user.email || ''}
                                    </div>
                                </div>
                                {isDesktopApp && (
                                    <button
                                        type="button"
                                        onClick={triggerSync}
                                        disabled={isSyncingActive}
                                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-900/40 dark:text-emerald-300 dark:border-emerald-800"
                                    >
                                        <RefreshCw className={`w-3 h-3 ${isSyncingActive ? 'animate-spin' : ''}`} />
                                        {isSyncingActive ? 'Syncing...' : 'Sync'}
                                    </button>
                                )}
                            </div>

                            <div className="mt-3 space-y-1">
                                <ResponsiveNavLink href={route('profile.edit')}>
                                    Profile
                                </ResponsiveNavLink>
                                <ResponsiveNavLink
                                    method="post"
                                    href={route('logout')}
                                    as="button"
                                >
                                    Log Out
                                </ResponsiveNavLink>
                            </div>
                        </div>
                    </div>
                </nav>

                {header && (
                    <header className="bg-white shadow dark:bg-gray-800 print:hidden">
                        <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                            {header}
                        </div>
                    </header>
                )}

                <main id="main-content" tabIndex={-1}>
                    {children}
                </main>

                <Toast
                    message={toast.message}
                    type={toast.type}
                    onClose={() => setToast({ ...toast, message: null })}
                />

                {/* Floating Action Buttons */}
                <div className="fixed bottom-6 right-6 z-50 flex flex-col gap-3 print:hidden">
                    {showScrollTop && (
                        <button
                            type="button"
                            onClick={scrollToTop}
                            className="p-3 bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 rounded-full shadow-lg border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 hover:shadow-xl hover:scale-110 transition-all focus:outline-none focus:ring-2 focus:ring-brand-500 dark:focus:ring-brand-400"
                            title="Scroll to Top"
                            aria-label="Scroll to top"
                        >
                            <ArrowUp className="h-6 w-6" aria-hidden="true" />
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={toggleTheme}
                        className="p-3 bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 rounded-full shadow-lg border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 hover:shadow-xl hover:scale-110 transition-all focus:outline-none focus:ring-2 focus:ring-brand-500 dark:focus:ring-brand-400"
                        title="Toggle Theme"
                        aria-label={theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'}
                    >
                        {theme === 'dark' ? <Sun className="h-6 w-6" aria-hidden="true" /> : <Moon className="h-6 w-6" aria-hidden="true" />}
                    </button>
                </div>
            </div>
        </>
    );
}
