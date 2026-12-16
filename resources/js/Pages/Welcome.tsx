import { PageProps } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import Dropdown from '@/Components/Dropdown';
import Modal from '@/Components/Modal';
import {
    Monitor,
    Printer,
    Cpu,
    Smartphone,
    Download,
    CheckCircle,
    Shield,
    Database,
    Microscope,
    ArrowRight,
    Sun,
    Moon,
    X,
    Key,
    User,
    HelpCircle
} from 'lucide-react';

interface SetupItem {
    id: string;
    title: string;
    description: string;
    platform: string;
    icon: any;
    size: string;
    version: string;
    releaseDate: string;
    fileUrl: string;
}

export default function Welcome({ auth, canonicalUrl, app_version }: PageProps<{ canonicalUrl?: string }>) {
    const user = auth.user;
    const appVersion = (app_version || '1.9.4').replace(/^v/i, '');
    const [showStickyBanner, setShowStickyBanner] = useState(true);
    const [selectedGuide, setSelectedGuide] = useState<'mac' | 'win' | null>(null);

    const [theme, setTheme] = useState(
        typeof window !== 'undefined' && localStorage.theme === 'dark' ? 'dark' : 'light'
    );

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

    // Apply theme on load
    useEffect(() => {
        if (localStorage.theme === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    }, []);

    const setups: SetupItem[] = [
        {
            id: 'desktop-win-x64-installer',
            title: 'LIMS Desktop Client Installer (Windows)',
            description: 'Standalone desktop setup installer for rapid clinical access on Windows. Supports hotkey label printing, offline specimen caching, and local scanner device interfacing.',
            platform: 'Windows (x64)',
            icon: Monitor,
            size: '185 MB',
            version: `v${appVersion}`,
            releaseDate: 'December 2026',
            fileUrl: `/downloads/somaxpert-${appVersion}-win.exe`
        },
        {
            id: 'desktop-mac-x64-dmg',
            title: 'LIMS Desktop Client (macOS Intel)',
            description: 'Standalone desktop application image for Mac (Intel chips). Built for rapid clinical access, hotkey label printing, and local device interfacing.',
            platform: 'macOS (Intel)',
            icon: Monitor,
            size: '200 MB',
            version: `v${appVersion}`,
            releaseDate: 'December 2026',
            fileUrl: `/downloads/somaxpert-${appVersion}-mac-x64.dmg`
        },
        {
            id: 'desktop-mac-arm64-dmg',
            title: 'LIMS Desktop Client (macOS Silicon)',
            description: 'Use the Intel build on Apple Silicon Macs via Rosetta until a native ARM64 package is published. Same features: offline sync, label printing, and local device interfacing.',
            platform: 'macOS (ARM64 / Rosetta)',
            icon: Monitor,
            size: '200 MB',
            version: `v${appVersion}`,
            releaseDate: 'December 2026',
            fileUrl: `/downloads/somaxpert-${appVersion}-mac-x64.dmg`
        }
    ];

    const siteUrl = (canonicalUrl || 'https://somaxpert.com').replace(/\/$/, '');
    const pageTitle = 'somaXpert — Clinical Laboratory LIMS & Desktop Client';
    const pageDescription =
        'somaXpert is a multi-tenant laboratory information management system (LIMS) for clinical labs: patient registration, billing, results, offline desktop sync, and hardware integration.';
    // Prefer the wider brand mark for social previews (tall lone logo crops poorly on OG cards).
    const ogImage = `${siteUrl}/somaxpert-logo-new-2.png`;
    const ogImageAlt = 'somaXpert laboratory LIMS logo';
    const jsonLd = {
        '@context': 'https://schema.org',
        '@graph': [
            {
                '@type': 'Organization',
                '@id': `${siteUrl}/#organization`,
                name: 'somaXpert',
                url: siteUrl,
                logo: {
                    '@type': 'ImageObject',
                    url: ogImage,
                },
            },
            {
                '@type': 'WebSite',
                '@id': `${siteUrl}/#website`,
                name: 'somaXpert',
                url: siteUrl,
                publisher: { '@id': `${siteUrl}/#organization` },
                inLanguage: 'en',
            },
            {
                '@type': 'WebPage',
                '@id': `${siteUrl}/#webpage`,
                url: siteUrl + '/',
                name: pageTitle,
                description: pageDescription,
                isPartOf: { '@id': `${siteUrl}/#website` },
                about: { '@id': `${siteUrl}/#software` },
                inLanguage: 'en',
            },
            {
                '@type': 'SoftwareApplication',
                '@id': `${siteUrl}/#software`,
                name: 'somaXpert',
                applicationCategory: 'HealthApplication',
                operatingSystem: 'Windows, macOS, Web',
                description: pageDescription,
                url: siteUrl,
                image: ogImage,
                offers: {
                    '@type': 'Offer',
                    availability: 'https://schema.org/InStock',
                },
                publisher: { '@id': `${siteUrl}/#organization` },
            },
            {
                '@type': 'FAQPage',
                '@id': `${siteUrl}/#faq`,
                mainEntity: [
                    {
                        '@type': 'Question',
                        name: 'How do I install somaXpert on macOS?',
                        acceptedAnswer: {
                            '@type': 'Answer',
                            text: 'Open the DMG, drag somaXpert.app into Applications, then run: xattr -cr /Applications/somaXpert.app. This removes the Gatekeeper quarantine tag common for direct-distributed apps.',
                        },
                    },
                    {
                        '@type': 'Question',
                        name: 'How do I install somaXpert on Windows?',
                        acceptedAnswer: {
                            '@type': 'Answer',
                            text: 'Run the Windows installer. If SmartScreen appears, click More info, then Run anyway. The app installs and places a desktop shortcut.',
                        },
                    },
                    {
                        '@type': 'Question',
                        name: 'Does somaXpert work offline?',
                        acceptedAnswer: {
                            '@type': 'Answer',
                            text: 'Yes. The Windows and macOS desktop clients support offline specimen caching and sync securely with the cloud when connectivity returns.',
                        },
                    },
                ],
            },
        ],
    };

    return (
        <>
            <Head title={pageTitle}>
                <meta head-key="description" name="description" content={pageDescription} />
                <meta
                    head-key="keywords"
                    name="keywords"
                    content="LIMS, laboratory information management system, clinical lab software, medical laboratory software, offline LIMS, lab billing, test results, somaXpert"
                />
                <meta head-key="robots" name="robots" content="index, follow, max-image-preview:large" />
                <link head-key="canonical" rel="canonical" href={`${siteUrl}/`} />
                <meta head-key="og:type" property="og:type" content="website" />
                <meta head-key="og:locale" property="og:locale" content="en_US" />
                <meta head-key="og:site_name" property="og:site_name" content="somaXpert" />
                <meta head-key="og:title" property="og:title" content={pageTitle} />
                <meta head-key="og:description" property="og:description" content={pageDescription} />
                <meta head-key="og:url" property="og:url" content={`${siteUrl}/`} />
                <meta head-key="og:image" property="og:image" content={ogImage} />
                <meta head-key="og:image:alt" property="og:image:alt" content={ogImageAlt} />
                <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
                <meta head-key="twitter:title" name="twitter:title" content={pageTitle} />
                <meta head-key="twitter:description" name="twitter:description" content={pageDescription} />
                <meta head-key="twitter:image" name="twitter:image" content={ogImage} />
                <meta head-key="twitter:image:alt" name="twitter:image:alt" content={ogImageAlt} />
                <meta head-key="theme-color" name="theme-color" content="#3e8189" />
                <script type="application/ld+json">{JSON.stringify(jsonLd)}</script>
            </Head>

            <div className="min-h-screen bg-gray-50 text-gray-900 dark:bg-gray-950 dark:text-gray-100 transition-colors duration-200">
                {/* Navbar */}
                <nav className="sticky top-0 z-40 bg-white/80 dark:bg-gray-900/80 backdrop-blur-md border-b border-gray-200 dark:border-gray-800 transition-colors">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                        <div className="flex h-16 justify-between items-center">
                            <div className="flex items-center gap-3">
                                <img src="/somaxpert-logo-lone.png" className="h-10 w-auto object-contain" alt="somaXpert laboratory LIMS logo" />
                                <span className="font-extrabold text-2xl tracking-wider text-gray-900 dark:text-white font-sans">
                                    soma<span className="text-[#3e8189] dark:text-[#51cbce] font-light"><strong>X</strong>pert</span>
                                </span>
                            </div>

                            <div className="flex items-center gap-4">
                                <button
                                    onClick={toggleTheme}
                                    className="p-2 text-gray-500 dark:text-gray-400 hover:text-[#3e8189] dark:hover:text-[#51cbce] transition-colors rounded-lg focus:outline-none"
                                    title="Toggle Theme"
                                >
                                    {theme === 'dark' ? <Sun className="h-5 w-5" /> : <Moon className="h-5 w-5" />}
                                </button>

                                {user ? (
                                    <Link
                                        href={route('dashboard')}
                                        className="inline-flex items-center px-4 py-2 text-sm font-bold text-white bg-gradient-to-r from-[#3e8189] to-[#51cbce] rounded-lg hover:opacity-90 shadow-md shadow-[#3e8189]/10 hover:shadow-lg transition-all duration-150"
                                    >
                                        Go to Dashboard
                                        <ArrowRight className="ml-2 h-4 w-4" />
                                    </Link>
                                ) : (
                                    <>
                                        {/* Desktop Links */}
                                        <div className="hidden sm:flex items-center gap-4">
                                            <Link
                                                href={route('login')}
                                                className="text-sm font-semibold text-gray-600 hover:text-[#3e8189] dark:text-gray-300 dark:hover:text-[#51cbce] transition-colors"
                                            >
                                                Log in
                                            </Link>
                                            {route().has('register') && (
                                                <Link
                                                    href={route('register')}
                                                    className="inline-flex items-center px-4 py-2 text-sm font-bold text-white bg-gradient-to-r from-[#3e8189] to-[#51cbce] rounded-lg hover:opacity-90 shadow-md shadow-[#3e8189]/10 hover:shadow-lg transition-all duration-150"
                                                >
                                                    Register Lab
                                                </Link>
                                            )}
                                        </div>

                                        {/* Mobile Dropdown */}
                                        <div className="sm:hidden flex items-center">
                                            <Dropdown>
                                                <Dropdown.Trigger>
                                                    <button className="p-2 text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors rounded-lg focus:outline-none">
                                                        <User className="h-5 w-5" />
                                                    </button>
                                                </Dropdown.Trigger>
                                                <Dropdown.Content align="right" width="48">
                                                    <Dropdown.Link href={route('login')}>Log in</Dropdown.Link>
                                                    {route().has('register') && (
                                                        <Dropdown.Link href={route('register')}>Register Lab</Dropdown.Link>
                                                    )}
                                                </Dropdown.Content>
                                            </Dropdown>
                                        </div>
                                    </>
                                )}
                            </div>
                        </div>
                    </div>
                </nav>

                {/* Hero Section */}
                <header className="relative py-20 overflow-hidden bg-gradient-to-b from-[#3e8189]/10 via-transparent to-transparent dark:from-[#3e8189]/5">
                    <div className="absolute top-0 left-1/2 -translate-x-1/2 w-full max-w-7xl h-full pointer-events-none opacity-20 dark:opacity-30">
                        <div className="absolute top-[-20%] left-[-10%] w-[500px] h-[500px] bg-[#3e8189] rounded-full blur-[120px]"></div>
                        <div className="absolute bottom-[-10%] right-[-10%] w-[600px] h-[600px] bg-[#51cbce] rounded-full blur-[150px]"></div>
                    </div>

                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center relative z-10">
                        <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#3e8189]/15 dark:bg-[#51cbce]/10 text-[#3e8189] dark:text-[#51cbce] text-xs font-semibold mb-6">
                            <Shield className="h-3.5 w-3.5" />
                            Multi-Tenant LIMS Enterprise Infrastructure
                        </div>
                        <p className="text-sm sm:text-base font-semibold tracking-[0.2em] uppercase text-[#3e8189] dark:text-[#51cbce] mb-4">
                            somaXpert
                        </p>
                        <h1 className="text-4xl sm:text-5xl lg:text-6xl font-black text-gray-900 dark:text-white tracking-tight mb-6">
                            <span className="block text-[#3e8189] dark:text-[#51cbce] mb-2">somaXpert</span>
                            Connect and Power Your <br />
                            Clinical Laboratory
                        </h1>
                        <p className="max-w-3xl mx-auto text-base sm:text-lg text-gray-600 dark:text-gray-300 leading-relaxed mb-8">
                            Unified laboratory information management for clinical labs. Register patients, orchestrate billing, automate sample processing, and keep working offline with our Windows and macOS desktop clients — syncing securely when you reconnect.
                        </p>

                        <div className="flex flex-wrap justify-center gap-4">
                            {user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="px-6 py-3 font-bold text-white bg-gradient-to-r from-[#3e8189] to-[#51cbce] rounded-xl hover:opacity-90 shadow-lg shadow-[#3e8189]/20 hover:scale-[1.02] transition-all duration-150"
                                >
                                    Access Lab Dashboard
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={route('login')}
                                        className="px-6 py-3 font-bold text-white bg-gradient-to-r from-[#3e8189] to-[#51cbce] rounded-xl hover:opacity-90 shadow-lg shadow-[#3e8189]/20 hover:scale-[1.02] transition-all duration-150"
                                    >
                                        Log in to Lab Portal
                                    </Link>
                                    {route().has('register') && (
                                        <Link
                                            href={route('register')}
                                            className="px-6 py-3 font-bold text-gray-700 bg-white border border-gray-300 dark:bg-gray-900 dark:text-gray-200 dark:border-gray-700 rounded-xl hover:bg-gray-50 dark:hover:bg-gray-800 hover:scale-[1.02] transition-all duration-150"
                                        >
                                            Register a New Lab
                                        </Link>
                                    )}
                                </>
                            )}
                        </div>
                    </div>
                </header>

                {/* Downloads Section */}
                <section className="py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 border-t border-gray-100 dark:border-gray-900">
                    <div className="text-center sm:text-left mb-12">
                        <h2 className="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white">
                            Download System Setups & Drivers
                        </h2>
                        <p className="mt-2 text-gray-600 dark:text-gray-400">
                            Download the desktop wrappers, thermal printer setups, and integration middleware required to connect your lab hardware.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                        {setups.map((setup) => {
                            const IconComponent = setup.icon;
                            return (
                                <div
                                    key={setup.id}
                                    className="flex flex-col bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800/80 rounded-2xl shadow-sm hover:shadow-md hover:border-[#3e8189]/40 dark:hover:border-[#51cbce]/40 transition-all duration-200 group overflow-hidden"
                                >
                                    <div className="p-6 flex-1">
                                        {/* Icon & Platform */}
                                        <div className="flex justify-between items-start mb-4">
                                            <div className="p-3 bg-[#3e8189]/10 dark:bg-[#51cbce]/10 text-[#3e8189] dark:text-[#51cbce] rounded-xl group-hover:bg-gradient-to-r group-hover:from-[#3e8189] group-hover:to-[#51cbce] group-hover:text-white transition-all duration-200">
                                                <IconComponent className="h-6 w-6" />
                                            </div>
                                            <span className="text-[10px] uppercase font-extrabold tracking-wider px-2.5 py-1 bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 rounded-md">
                                                {setup.platform}
                                            </span>
                                        </div>

                                        {/* Title & Desc */}
                                        <h3 className="text-lg font-bold text-gray-900 dark:text-white mb-2">
                                            {setup.title}
                                        </h3>
                                        <p className="text-sm text-gray-600 dark:text-gray-400 leading-relaxed">
                                            {setup.description}
                                        </p>
                                    </div>

                                    {/* Footer Info */}
                                    <div className="px-6 py-4 bg-gray-50/50 dark:bg-gray-900/30 border-t border-gray-200/60 dark:border-gray-800/50 flex items-center justify-between">
                                        <div className="text-[11px] text-gray-500 dark:text-gray-400">
                                            <span className="font-semibold text-gray-700 dark:text-gray-300">{setup.version}</span>
                                            <span className="mx-1.5">•</span>
                                            <span>{setup.size}</span>
                                            <span className="mx-1.5">•</span>
                                            <span>{setup.releaseDate}</span>
                                        </div>

                                        <div className="flex items-center gap-4">
                                            <button
                                                onClick={(e) => {
                                                    e.preventDefault();
                                                    setSelectedGuide(setup.platform.includes('macOS') ? 'mac' : 'win');
                                                }}
                                                className="inline-flex items-center gap-1 text-[11px] font-bold text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200 transition-colors"
                                            >
                                                <HelpCircle className="h-3.5 w-3.5" />
                                                Install Guide
                                            </button>

                                            <a
                                                href={setup.fileUrl}
                                                className="inline-flex items-center gap-1.5 text-xs font-bold text-white bg-gradient-to-r from-[#3e8189] to-[#51cbce] hover:opacity-90 transition-opacity px-3 py-1.5 rounded-lg shadow-sm"
                                                onClick={(e) => {
                                                    if (setup.fileUrl === '#') {
                                                        e.preventDefault();
                                                        alert(`${setup.title} setup file is being prepared and will start downloading shortly!`);
                                                    }
                                                }}
                                            >
                                                <Download className="h-4 w-4" />
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </section>

                {/* Ecosystem Features */}
                <section className="py-16 bg-white dark:bg-gray-900/30 border-t border-gray-100 dark:border-gray-900">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                        <div className="text-center mb-12">
                            <h2 className="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white">
                                Why Connect With somaXpert LIMS?
                            </h2>
                            <p className="mt-2 text-gray-600 dark:text-gray-400">
                                Built specifically for advanced labs, our integrations bring cloud management and local device execution together.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8">
                            <div className="p-6 bg-gray-50/50 dark:bg-gray-900/40 border dark:border-gray-800 rounded-2xl">
                                <Database className="h-6 w-6 text-[#3e8189] dark:text-[#51cbce] mb-4" />
                                <h4 className="text-md font-bold mb-2">Isolated Tenancy</h4>
                                <p className="text-xs text-gray-600 dark:text-gray-400 leading-relaxed">
                                    Every lab runs on its own isolated space. Your data, pricing matrices, HMO contracts, and patients are securely protected.
                                </p>
                            </div>
                            <div className="p-6 bg-gray-50/50 dark:bg-gray-900/40 border dark:border-gray-800 rounded-2xl">
                                <Printer className="h-6 w-6 text-[#3e8189] dark:text-[#51cbce] mb-4" />
                                <h4 className="text-md font-bold mb-2">Barcode Automation</h4>
                                <p className="text-xs text-gray-600 dark:text-gray-400 leading-relaxed">
                                    Print barcode labels at sample collection. Generate QRcode for result verification .
                                </p>
                            </div>
                            <div className="p-6 bg-gray-50/50 dark:bg-gray-900/40 border dark:border-gray-800 rounded-2xl">
                                <Cpu className="h-6 w-6 text-[#3e8189] dark:text-[#51cbce] mb-4" />
                                <h4 className="text-md font-bold mb-2">Sharable Result</h4>
                                <p className="text-xs text-gray-600 dark:text-gray-400 leading-relaxed">
                                    All Invoice and Results generated can be downloaded, printed, and shared.
                                </p>
                            </div>
                            <div className="p-6 bg-gray-50/50 dark:bg-gray-900/40 border dark:border-gray-800 rounded-2xl">
                                <CheckCircle className="h-6 w-6 text-[#3e8189] dark:text-[#51cbce] mb-4" />
                                <h4 className="text-md font-bold mb-2">Pathologist Signoff</h4>
                                <p className="text-xs text-gray-600 dark:text-gray-400 leading-relaxed">
                                    Verified results are stamped with pathologist digital signatures and sent directly to hospitals, patients, or HMO portals.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                {/* Footer */}
                <footer className="bg-white dark:bg-gray-950 border-t border-gray-200 dark:border-gray-900 py-12">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center text-sm text-gray-500 dark:text-gray-400">
                        <p>© {new Date().getFullYear()} somaXpert — Enterprise Laboratory Information Management System. All rights reserved.</p>
                        <p className="mt-2 text-xs text-gray-400 dark:text-gray-600">
                            Powering secure multi-tenant diagnostic clinics.
                        </p>
                    </div>
                </footer>

                {/* Floating Sticky Activation Key CTA */}
                {showStickyBanner && (
                    <div className="fixed bottom-6 right-6 z-50 max-w-sm w-full sm:w-auto hover:scale-[1.02] active:scale-[0.98] transition-all duration-300">
                        <div className="bg-gradient-to-r from-[#3e8189] to-[#51cbce] p-4 pr-12 rounded-2xl shadow-xl shadow-[#3e8189]/30 text-white relative flex items-center gap-3 border border-white/10">
                            <div className="h-10 w-10 bg-white/15 rounded-xl flex items-center justify-center shrink-0">
                                <Key className="h-5 w-5 text-white" />
                            </div>
                            <div>
                                <h4 className="text-xs font-extrabold uppercase tracking-wider text-white/80">Need Subscription Key?</h4>
                                <Link
                                    href={route('purchase-key.show')}
                                    className="text-sm font-black text-white hover:underline flex items-center gap-1 mt-0.5"
                                >
                                    Buy Your Activation Key
                                    <ArrowRight className="h-4 w-4" />
                                </Link>
                            </div>
                            <button
                                onClick={() => setShowStickyBanner(false)}
                                className="absolute top-3 right-3 p-1 text-white/60 hover:text-white rounded-lg transition-colors"
                                title="Dismiss"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                )}

                {/* Installation Guide Modal */}
                <Modal show={selectedGuide !== null} onClose={() => setSelectedGuide(null)} maxWidth="xl">
                    <div className="p-6 relative dark:bg-gray-900">
                        <button
                            onClick={() => setSelectedGuide(null)}
                            className="absolute top-4 right-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
                        >
                            <X className="h-5 w-5" />
                        </button>

                        <div className="flex items-center gap-3 mb-6">
                            <div className="p-3 rounded-full bg-[#3e8189]/10 dark:bg-[#51cbce]/10 text-[#3e8189] dark:text-[#51cbce]">
                                <Shield className="h-6 w-6" />
                            </div>
                            <div>
                                <h2 className="text-xl font-black text-gray-900 dark:text-white">
                                    {selectedGuide === 'mac' ? 'macOS' : 'Windows'} Installation Guide
                                </h2>
                                <p className="text-sm text-gray-500 dark:text-gray-400">
                                    How to bypass security warnings
                                </p>
                            </div>
                        </div>

                        <div className="space-y-4 text-sm text-gray-600 dark:text-gray-300">
                            {selectedGuide === 'mac' ? (
                                <>
                                    <p>Because somaXpert is distributed directly to partner labs and not via the Apple App Store, macOS Gatekeeper may display a warning saying the app is <strong>"damaged"</strong> or <strong>"cannot be verified"</strong>. This is a normal Apple security feature for unsigned apps.</p>

                                    <div className="bg-gray-50 dark:bg-gray-800 p-4 rounded-xl border border-gray-100 dark:border-gray-700">
                                        <h3 className="font-bold text-gray-900 dark:text-white mb-2">Step 1: Extract & Move</h3>
                                        <ul className="list-decimal pl-4 space-y-1 text-gray-600 dark:text-gray-400">
                                            <li>Open the downloaded <code>{`somaxpert-${appVersion}-mac-x64.dmg`}</code></li>
                                            <li>Drag <strong>somaXpert.app</strong> into your Mac's Applications folder.</li>
                                        </ul>
                                    </div>

                                    <div className="bg-gray-50 dark:bg-gray-800 p-4 rounded-xl border border-gray-100 dark:border-gray-700">
                                        <h3 className="font-bold text-gray-900 dark:text-white mb-2">Step 2: Bypass "Damaged" Error</h3>
                                        <p className="mb-2">Open the <strong>Terminal</strong> app on your Mac and run this exact command to remove the quarantine tag:</p>
                                        <div className="bg-gray-900 text-green-400 p-3 rounded-lg font-mono text-xs overflow-x-auto select-all">
                                            xattr -cr /Applications/somaXpert.app
                                        </div>
                                        <p className="mt-2 text-xs text-gray-500"><em>(If prompted, type your Mac password. It will be invisible as you type.)</em></p>
                                    </div>
                                    <p className="text-center font-bold text-gray-800 dark:text-gray-200 pt-2">You can now open somaXpert smoothly from Applications!</p>
                                </>
                            ) : (
                                <>
                                    <p>Because this app is distributed directly and not listed on the Microsoft Store, Windows Defender SmartScreen will show a blue warning screen preventing it from running.</p>

                                    <div className="bg-gray-50 dark:bg-gray-800 p-4 rounded-xl border border-gray-100 dark:border-gray-700">
                                        <h3 className="font-bold text-gray-900 dark:text-white mb-3">How to bypass the blue SmartScreen:</h3>
                                        <ol className="list-decimal pl-4 space-y-2 text-gray-600 dark:text-gray-400">
                                            <li>Run the <code>{`somaxpert-${appVersion}-win.exe`}</code> installer.</li>
                                            <li>When the blue "Windows protected your PC" screen appears, click the <strong>"More info"</strong> text link just beneath the warning.</li>
                                            <li>A new button will appear at the bottom. Click <strong>"Run anyway"</strong>.</li>
                                        </ol>
                                    </div>
                                    <p className="text-center font-bold text-gray-800 dark:text-gray-200 pt-2">The installer will now run, and a shortcut will be placed on your desktop!</p>
                                </>
                            )}
                        </div>

                        <div className="mt-8 flex justify-end">
                            <button
                                onClick={() => setSelectedGuide(null)}
                                className="px-5 py-2 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-900 dark:text-white font-bold rounded-lg transition-colors"
                            >
                                Got it
                            </button>
                        </div>
                    </div>
                </Modal>
            </div>
        </>
    );
}
