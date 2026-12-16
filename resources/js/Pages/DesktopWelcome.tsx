import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, useEffect, useCallback } from 'react';
import {
    Cloud,
    FlaskConical,
    Monitor,
    CheckCircle,
    ArrowRight,
    ChevronLeft,
    Sun,
    Moon,
} from 'lucide-react';

// ─── Phase enum ───────────────────────────────────────────
type Phase = 'splash' | 'onboarding' | 'landing';

// ─── Onboarding slide data ────────────────────────────────
const slides = [
    {
        icon: Cloud,
        gradient: 'linear-gradient(135deg, #3e8189, #2a9d8f)',
        title: 'Cloud‑Powered LIMS',
        description:
            'Your laboratory runs on a secure, multi‑tenant cloud infrastructure. Access patient records, test results, and billing from anywhere — your data is always backed up and always available.',
        bullets: [
            'Multi‑tenant isolation per laboratory',
            'Automatic cloud backups',
            'Access from any browser or desktop client',
        ],
    },
    {
        icon: FlaskConical,
        gradient: 'linear-gradient(135deg, #51cbce, #3e8189)',
        title: 'Complete Lab Management',
        description:
            'Register patients, create test orders, manage billing and payments, enter and verify results — all in one streamlined workflow designed for clinical laboratories.',
        bullets: [
            'Patient registration & demographics',
            'Comprehensive billing & accounting',
            'Result entry with pathologist sign‑off',
        ],
    },
    {
        icon: Monitor,
        gradient: 'linear-gradient(135deg, #2a9d8f, #51cbce)',
        title: 'Desktop Integration',
        description:
            'The somaXpert desktop client brings native‑like speed to your lab. Print barcode labels with a hotkey, interface local analyzers, and work even when connectivity is limited.',
        bullets: [
            'Hotkey barcode label printing',
            'Local analyzer interfacing',
            'Optimized for daily clinical workflows',
        ],
    },
];

export default function DesktopWelcome() {
    const { app_version } = usePage<any>().props;
    // ─── State ────────────────────────────────────────────
    const hasSeenOnboarding =
        typeof window !== 'undefined' && localStorage.getItem('somaxpert_onboarded') === '1';

    const [phase, setPhase] = useState<Phase>(hasSeenOnboarding ? 'splash' : 'splash');
    const [slideIndex, setSlideIndex] = useState(0);
    const [fadeIn, setFadeIn] = useState(false);
    const [slideDirection, setSlideDirection] = useState<'left' | 'right'>('right');
    const [slideAnimating, setSlideAnimating] = useState(false);

    // Theme
    const [theme, setTheme] = useState(
        typeof window !== 'undefined' && localStorage.theme === 'dark' ? 'dark' : 'light'
    );

    const toggleTheme = () => {
        const next = theme === 'dark' ? 'light' : 'dark';
        setTheme(next);
        localStorage.setItem('theme', next);
        document.documentElement.classList.toggle('dark', next === 'dark');
    };

    useEffect(() => {
        if (localStorage.theme === 'dark') document.documentElement.classList.add('dark');
        else document.documentElement.classList.remove('dark');
    }, []);

    // ─── Preload Login Page Component ────────────────────
    useEffect(() => {
        // Asynchronously preload Login chunk into browser cache
        import('./Auth/Login');
    }, []);

    const skipSplash = useCallback(() => {
        setFadeIn(false);
        setTimeout(() => {
            if (hasSeenOnboarding) {
                setPhase('landing');
            } else {
                setPhase('onboarding');
            }
            setFadeIn(true);
        }, 150);
    }, [hasSeenOnboarding]);

    // ─── Splash auto‑advance ──────────────────────────────
    useEffect(() => {
        setFadeIn(true);
        const timer = setTimeout(() => {
            skipSplash();
        }, 800);
        return () => clearTimeout(timer);
    }, [skipSplash]);

    // ─── Slide navigation ─────────────────────────────────
    const goToSlide = useCallback(
        (nextIndex: number, direction: 'left' | 'right') => {
            if (slideAnimating) return;
            setSlideAnimating(true);
            setSlideDirection(direction);
            setTimeout(() => {
                setSlideIndex(nextIndex);
                setSlideAnimating(false);
            }, 200);
        },
        [slideAnimating]
    );

    const nextSlide = () => {
        if (slideIndex < slides.length - 1) {
            goToSlide(slideIndex + 1, 'right');
        } else {
            finishOnboarding();
        }
    };

    const prevSlide = () => {
        if (slideIndex > 0) {
            goToSlide(slideIndex - 1, 'left');
        }
    };

    const finishOnboarding = () => {
        localStorage.setItem('somaxpert_onboarded', '1');
        setFadeIn(false);
        setTimeout(() => {
            setPhase('landing');
            setFadeIn(true);
        }, 150);
    };

    // ═══════════════════════════════════════════════════════
    // PHASE 1 — Splash Screen
    // ═══════════════════════════════════════════════════════
    if (phase === 'splash') {
        return (
            <>
                <Head title="somaXpert — Loading" />
                <div 
                    onClick={skipSplash}
                    title="Click to skip"
                    className="min-h-screen flex flex-col items-center justify-center bg-gradient-to-br from-gray-50 via-white to-[#3e8189]/5 dark:from-gray-950 dark:via-gray-900 dark:to-[#3e8189]/10 transition-colors duration-300 cursor-pointer select-none"
                >
                    {/* Ambient glow */}
                    <div className="absolute inset-0 overflow-hidden pointer-events-none">
                        <div className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] bg-[#3e8189]/15 dark:bg-[#51cbce]/10 rounded-full blur-[160px] animate-pulse" />
                    </div>

                    <div
                        className={`relative z-10 flex flex-col items-center transition-all duration-700 ${fadeIn ? 'opacity-100 translate-y-0 scale-100' : 'opacity-0 translate-y-6 scale-95'}`}
                    >
                        {/* Logo */}
                        <div className="relative mb-8">
                            <div className="absolute inset-0 bg-gradient-to-br from-[#3e8189]/20 to-[#51cbce]/20 rounded-3xl blur-2xl scale-125" />
                            <img
                                src="/somaxpert-logo-new-2.png"
                                alt="somaXpert Logo"
                                className="relative w-48 h-48 object-contain drop-shadow-2xl"
                            />
                        </div>

                        {/* Brand text */}
                        <h1 className="text-4xl font-extrabold tracking-wider text-gray-900 dark:text-white mb-3">
                            soma
                            <span className="text-[#3e8189] dark:text-[#51cbce] font-light">
                                <strong>X</strong>pert
                            </span>
                        </h1>
                        <p className="text-sm text-gray-500 dark:text-gray-400 tracking-widest uppercase font-medium">
                            Laboratory Information Management
                        </p>

                        {/* Loading dots */}
                        <div className="flex gap-1.5 mt-10">
                            {[0, 1, 2].map((i) => (
                                <div
                                    key={i}
                                    className="w-2 h-2 rounded-full bg-[#3e8189] dark:bg-[#51cbce]"
                                    style={{
                                        animation: `pulse 1.4s ease-in-out ${i * 0.2}s infinite`,
                                    }}
                                />
                            ))}
                        </div>
                    </div>

                    <style>{`
                        @keyframes pulse {
                            0%, 80%, 100% { opacity: 0.3; transform: scale(0.8); }
                            40% { opacity: 1; transform: scale(1.2); }
                        }
                    `}</style>
                </div>
            </>
        );
    }

    // ═══════════════════════════════════════════════════════
    // PHASE 2 — Onboarding Slides
    // ═══════════════════════════════════════════════════════
    if (phase === 'onboarding') {
        const slide = slides[slideIndex];
        const Icon = slide.icon;

        return (
            <>
                <Head title="somaXpert — Get Started" />
                <div
                    className={`min-h-screen flex flex-col bg-gray-50 dark:bg-gray-950 transition-all duration-500 ${fadeIn ? 'opacity-100' : 'opacity-0'}`}
                >
                    {/* Top bar */}
                    <div className="flex items-center justify-between px-8 py-6 bg-white/60 dark:bg-gray-900/60 backdrop-blur-md border-b border-gray-200/50 dark:border-gray-800/50">
                        <div className="flex items-center gap-3">
                            <img src="/somaxpert-logo-lone.png" className="h-9 w-auto" alt="Logo" />
                            <span className="font-extrabold text-xl text-gray-900 dark:text-white tracking-wider">
                                soma<span className="text-[#3e8189] dark:text-[#51cbce] font-light"><strong>X</strong>pert</span>
                            </span>
                        </div>
                        <div className="flex items-center gap-3">
                            <button
                                onClick={toggleTheme}
                                className="p-2.5 text-gray-500 dark:text-gray-400 hover:text-[#3e8189] dark:hover:text-[#51cbce] bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-xl transition-all duration-150"
                                title="Toggle Theme"
                            >
                                {theme === 'dark' ? <Sun className="h-5 w-5" /> : <Moon className="h-5 w-5" />}
                            </button>
                            <button
                                onClick={finishOnboarding}
                                className="px-4 py-2 text-sm font-bold text-gray-600 dark:text-gray-300 bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-xl transition-all duration-150"
                            >
                                Skip
                            </button>
                        </div>
                    </div>

                    {/* Slide content */}
                    <div className="flex-1 flex items-center justify-center px-8">
                        <div
                            className={`max-w-2xl w-full text-center transition-all duration-300 ${
                                slideAnimating
                                    ? slideDirection === 'right'
                                        ? 'opacity-0 -translate-x-12'
                                        : 'opacity-0 translate-x-12'
                                    : 'opacity-100 translate-x-0'
                            }`}
                        >
                            {/* Icon circle */}
                            <div className="flex justify-center mb-8">
                                <div
                                    className="w-28 h-28 rounded-3xl flex items-center justify-center shadow-2xl"
                                    style={{ background: slide.gradient, boxShadow: '0 20px 40px -10px rgba(62, 129, 137, 0.35)' }}
                                >
                                    <Icon className="h-14 w-14 text-white" style={{ color: 'white' }} />
                                </div>
                            </div>

                            {/* Title */}
                            <h2 className="text-3xl sm:text-4xl font-black text-gray-900 dark:text-white mb-4">
                                {slide.title}
                            </h2>

                            {/* Description */}
                            <p className="text-base text-gray-600 dark:text-gray-300 leading-relaxed max-w-lg mx-auto mb-8">
                                {slide.description}
                            </p>

                            {/* Bullets */}
                            <div className="flex flex-col items-center gap-3">
                                {slide.bullets.map((bullet, i) => (
                                    <div
                                        key={i}
                                        className="flex items-center gap-2.5 text-sm text-gray-700 dark:text-gray-300"
                                    >
                                        <CheckCircle className="h-4 w-4 text-[#3e8189] dark:text-[#51cbce] shrink-0" />
                                        {bullet}
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Bottom navigation */}
                    <div className="px-8 py-8 flex items-center justify-between bg-white/60 dark:bg-gray-900/60 backdrop-blur-md border-t border-gray-200/50 dark:border-gray-800/50">
                        {/* Back button */}
                        <button
                            onClick={prevSlide}
                            disabled={slideIndex === 0}
                            className="flex items-center gap-1.5 text-sm font-bold px-4 py-2.5 rounded-xl transition-all duration-150"
                            style={{
                                color: slideIndex === 0 ? '#d1d5db' : '#4b5563',
                                backgroundColor: slideIndex === 0 ? 'transparent' : '#f3f4f6',
                                cursor: slideIndex === 0 ? 'not-allowed' : 'pointer',
                            }}
                        >
                            <ChevronLeft className="h-4 w-4" />
                            Back
                        </button>

                        {/* Dots */}
                        <div className="flex gap-2.5 items-center">
                            {slides.map((_, i) => (
                                <button
                                    key={i}
                                    onClick={() => goToSlide(i, i > slideIndex ? 'right' : 'left')}
                                    className="rounded-full transition-all duration-300"
                                    style={{
                                        height: '10px',
                                        width: i === slideIndex ? '32px' : '10px',
                                        background: i === slideIndex
                                            ? 'linear-gradient(to right, #3e8189, #51cbce)'
                                            : '#d1d5db',
                                    }}
                                />
                            ))}
                        </div>

                        {/* Next / Get Started */}
                        <button
                            onClick={nextSlide}
                            className="flex items-center gap-1.5 text-sm font-bold text-white px-6 py-2.5 rounded-xl hover:opacity-90 transition-all duration-150"
                            style={{ background: 'linear-gradient(to right, #3e8189, #51cbce)', boxShadow: '0 4px 14px -3px rgba(62, 129, 137, 0.4)' }}
                        >
                            {slideIndex === slides.length - 1 ? 'Get Started' : 'Next'}
                            <ArrowRight className="h-4 w-4" style={{ color: 'white' }} />
                        </button>
                    </div>
                </div>
            </>
        );
    }

    // ═══════════════════════════════════════════════════════
    // PHASE 3 — Login / Register Landing (Native Launcher Aesthetic)
    // ═══════════════════════════════════════════════════════
    return (
        <>
            <Head title="somaXpert — Launcher" />
            <div
                className={`min-h-screen flex items-center justify-center bg-gray-50 dark:bg-gray-950 transition-all duration-700 ${fadeIn ? 'opacity-100' : 'opacity-0'}`}
                style={{
                    backgroundImage: theme === 'dark' 
                        ? 'radial-gradient(circle at top right, rgba(62, 129, 137, 0.15), transparent 40%), radial-gradient(circle at bottom left, rgba(81, 203, 206, 0.15), transparent 40%)' 
                        : 'radial-gradient(circle at top right, rgba(62, 129, 137, 0.08), transparent 40%), radial-gradient(circle at bottom left, rgba(81, 203, 206, 0.08), transparent 40%)'
                }}
            >
                {/* Theme toggle (Subtle, absolutely positioned) */}
                <button
                    onClick={toggleTheme}
                    className="absolute top-6 right-6 p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors rounded-full hover:bg-gray-200/50 dark:hover:bg-gray-800/50"
                    title="Toggle Theme"
                >
                    {theme === 'dark' ? <Sun className="h-5 w-5" /> : <Moon className="h-5 w-5" />}
                </button>

                {/* Main Launcher Card (Glassmorphism) */}
                <div className="relative w-full max-w-md mx-4">
                    {/* Glow behind card */}
                    <div className="absolute -inset-1 bg-gradient-to-r from-[#3e8189]/30 to-[#51cbce]/30 rounded-[2rem] blur-xl opacity-50 dark:opacity-40" />
                    
                    <div className="relative bg-white/70 dark:bg-gray-900/70 backdrop-blur-2xl border border-white/50 dark:border-gray-700/50 rounded-[2rem] p-10 shadow-2xl flex flex-col items-center text-center">
                        
                        {/* Launcher Branding */}
                        <div className="mb-6 flex flex-col items-center">
                            <div className="w-20 h-20 bg-gradient-to-br from-[#3e8189]/10 to-[#51cbce]/10 rounded-2xl flex items-center justify-center mb-4 shadow-inner border border-gray-100 dark:border-gray-800">
                                <img src="/somaxpert-logo-lone.png" alt="Logo" className="w-12 h-12 object-contain drop-shadow-md" />
                            </div>
                            <h1 className="text-2xl font-black text-gray-900 dark:text-white tracking-wider">
                                soma<span className="text-[#3e8189] dark:text-[#51cbce] font-light"><strong>X</strong>pert</span>
                            </h1>
                            <div className="flex items-center gap-2 mt-2">
                                <div className="h-1.5 w-1.5 rounded-full bg-green-500 animate-pulse" />
                                <span className="text-xs font-semibold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                                    Desktop Client Ready
                                </span>
                            </div>
                        </div>

                        <p className="text-sm text-gray-600 dark:text-gray-300 mb-10 leading-relaxed px-4">
                            Connect to your laboratory workspace. First-time logins will automatically securely sync your lab data from the cloud.
                        </p>

                        {/* Action Buttons */}
                        <div className="w-full flex flex-col gap-4">
                            <Link
                                href="/login"
                                className="group relative flex items-center justify-center gap-2 w-full px-6 py-4 bg-gray-900 dark:bg-white text-white dark:text-gray-900 text-sm font-bold rounded-xl overflow-hidden transition-all duration-300 hover:shadow-lg hover:shadow-gray-900/20 dark:hover:shadow-white/20 hover:scale-[1.02]"
                            >
                                <div className="absolute inset-0 bg-gradient-to-r from-[#3e8189] to-[#51cbce] opacity-0 group-hover:opacity-100 transition-opacity duration-300" />
                                <span className="relative z-10 flex items-center gap-2">
                                    Connect & Log In
                                    <ArrowRight className="h-4 w-4 transition-transform duration-300 group-hover:translate-x-1" />
                                </span>
                            </Link>

                            {route().has('register') && (
                                <a
                                    href="https://somaxpert.com/register"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="flex items-center justify-center w-full px-6 py-3.5 text-sm font-bold text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-gray-800 rounded-xl transition-all duration-200"
                                >
                                    Register New Laboratory
                                </a>
                            )}
                        </div>

                        {/* Version info */}
                        <div className="mt-8 text-[10px] text-gray-400 dark:text-gray-500 font-medium">
                            Version {app_version || '1.9.4'} (Native Build)
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
