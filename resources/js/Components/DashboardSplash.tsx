import { useCallback, useEffect, useState } from 'react';

const SESSION_KEY = 'somaxpert_dashboard_splash_seen';

/**
 * Brief branded splash over the dashboard (once per browser session).
 * Click anywhere to dismiss early.
 */
export default function DashboardSplash() {
    const [visible, setVisible] = useState(() => {
        if (typeof window === 'undefined') return false;
        return sessionStorage.getItem(SESSION_KEY) !== '1';
    });
    const [fadeIn, setFadeIn] = useState(false);
    const [leaving, setLeaving] = useState(false);

    const dismiss = useCallback(() => {
        if (leaving) return;
        setLeaving(true);
        setFadeIn(false);
        sessionStorage.setItem(SESSION_KEY, '1');
        window.setTimeout(() => setVisible(false), 320);
    }, [leaving]);

    useEffect(() => {
        if (!visible) return;
        const enter = window.setTimeout(() => setFadeIn(true), 20);
        const auto = window.setTimeout(dismiss, 1600);
        return () => {
            window.clearTimeout(enter);
            window.clearTimeout(auto);
        };
    }, [visible, dismiss]);

    if (!visible) return null;

    return (
        <div
            role="dialog"
            aria-label="somaXpert"
            aria-modal="true"
            onClick={dismiss}
            title="Click to continue"
            className={`fixed inset-0 z-[100] flex cursor-pointer select-none flex-col items-center justify-center bg-gradient-to-br from-gray-50 via-white to-[#3e8189]/10 dark:from-gray-950 dark:via-gray-900 dark:to-[#3e8189]/15 transition-opacity duration-300 ${
                leaving ? 'opacity-0' : 'opacity-100'
            }`}
        >
            <div className="pointer-events-none absolute inset-0 overflow-hidden">
                <div className="absolute left-1/2 top-1/2 h-[28rem] w-[28rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#3e8189]/15 blur-[140px] animate-pulse dark:bg-[#51cbce]/10" />
            </div>

            <div
                className={`relative z-10 flex flex-col items-center transition-all duration-700 ${
                    fadeIn ? 'translate-y-0 scale-100 opacity-100' : 'translate-y-5 scale-95 opacity-0'
                }`}
            >
                <div className="relative mb-6">
                    <div className="absolute inset-0 scale-125 rounded-3xl bg-gradient-to-br from-[#3e8189]/25 to-[#51cbce]/20 blur-2xl" />
                    <img
                        src="/somaxpert-logo-new-2.png"
                        alt="somaXpert"
                        className="relative h-36 w-36 object-contain drop-shadow-2xl sm:h-44 sm:w-44"
                    />
                </div>

                <h1 className="mb-2 text-3xl font-extrabold tracking-wider text-gray-900 dark:text-white sm:text-4xl">
                    soma
                    <span className="font-light text-[#3e8189] dark:text-[#51cbce]">
                        <strong>X</strong>pert
                    </span>
                </h1>
                <p className="text-xs font-medium uppercase tracking-[0.2em] text-gray-500 dark:text-gray-400">
                    Laboratory Information Management
                </p>
            </div>
        </div>
    );
}
