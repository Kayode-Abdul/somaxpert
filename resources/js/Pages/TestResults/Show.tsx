import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm, router, usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { ArrowLeft, Printer, Download, Shield, AlertTriangle, CheckCircle, Activity, User, Calendar, FileText, Upload, Check, Share2, Mail, Pencil, FileSpreadsheet } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatDate } from '@/Utils/dateUtils';
import { hasAnyPermission, hasPermission as userHasPermission } from '@/Utils/permissions';
import React from 'react';
import axios from 'axios';
import SafeHtml from '@/Components/SafeHtml';

/** Embed QR as data-URL so print iframes don't lose the external image. */
async function toQrDataUrl(remoteUrl: string): Promise<string> {
    try {
        const res = await fetch(remoteUrl, { mode: 'cors' });
        if (res.ok) {
            const blob = await res.blob();
            return await new Promise<string>((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = () => resolve(String(reader.result || remoteUrl));
                reader.onerror = () => reject(reader.error);
                reader.readAsDataURL(blob);
            });
        }
    } catch (_) {
        // fall through to canvas approach
    }

    return await new Promise<string>((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
            try {
                const canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth || 150;
                canvas.height = img.naturalHeight || 150;
                const ctx = canvas.getContext('2d');
                if (!ctx) {
                    resolve(remoteUrl);
                    return;
                }
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0);
                resolve(canvas.toDataURL('image/png'));
            } catch (_) {
                resolve(remoteUrl);
            }
        };
        img.onerror = () => resolve(remoteUrl);
        img.src = remoteUrl;
    });
}

interface Lab {
    id: number;
    name: string;
    email?: string;
    phone?: string;
    address?: string;
    header_url?: string;
    footer_url?: string;
    pdf_margin_top?: string;
    web_margin_top?: string;
    web_margin_bottom?: string;
    hidden_signature_departments?: Array<{name: string, hide_when_verified: boolean}>;
    signatory_rules?: {
        default_mode?: 'single' | 'dual';
        departments?: Array<{ name: string; mode: 'single' | 'dual' }>;
    } | null;
    signature_pad_url?: string;
    currency?: string;
    show_amended_indicator?: boolean;
}

interface TestResult {
    id: number;
    test_order_id: number;
    result_value: string;
    result_type: string | null;
    reference_range: string | null;
    units: string | null;
    is_abnormal: boolean;
    is_critical?: boolean;
    is_amended?: boolean;
    revision?: number;
    amendment_reason?: string | null;
    amended_at?: string | null;
    notes: string | null;
    critical_alerts?: CriticalAlertRow[];
    open_critical_alerts?: CriticalAlertRow[];
    criticalAlerts?: CriticalAlertRow[];
    openCriticalAlerts?: CriticalAlertRow[];
    verified_by: number | null;
    verified_at: string | null;
    subtest_results: any;
    sensitivities?: any[];
    culture_isolates?: any[];
    created_at: string;
    printed_at?: string | null;
    test_order: {
        id: number;
        order_number: string;
        ordered_at: string;
        sample_type?: string;
        patient_type?: string;
        hmo?: {
            id: number;
            name: string;
            type?: string;
        };
        patient: {
            id: number;
            patient_id: string;
            first_name: string;
            last_name: string;
            sex?: string;
            date_of_birth?: string;
            phone?: string;
            age?: number;
            patient_type?: string;
            hmo_type?: string;
            hmo?: {
                id: number;
                name: string;
            };
        };
        test: {
            id: number;
            test_name: string;
            test_code?: string;
            department?: string;
            parent_id?: number | null;
            subtest_definitions?: any[];
            category?: {
                id: number;
                name: string;
            };
        };
        hospital?: {
            id: number;
            name: string;
        };
        doctor?: {
            id: number;
            name: string;
        };
        lab: Lab;
        selected_subtests?: string[];
    };
    order_number: string;
    entered_by?: number | null;
    verified_by_user?: {
        id: number;
        first_name: string;
        last_name: string;
        signature_path?: string;
    };
    verifiedBy?: {
        id: number;
        first_name: string;
        last_name: string;
        signature_path?: string;
    };
    enteredBy?: {
        id: number;
        first_name: string;
        last_name: string;
        signature_path?: string;
    };
}

interface CriticalAlertRow {
    id: number;
    test_result_id: number;
    test_name?: string | null;
    analyte?: string | null;
    result_value: string;
    flag: string;
    critical_low?: string | number | null;
    critical_high?: string | number | null;
    detected_at?: string | null;
    notified_to?: string | null;
    acknowledged_at?: string | null;
    ack_note?: string | null;
    acknowledged_by?: { first_name: string; last_name: string } | null;
}

export default function Show({ auth, results, lab, order_number, hospitalBlocked, batchBalance, orderPatientType, criticalAlerts = [] }: PageProps<{ results: TestResult[]; lab?: Lab; order_number: string; hospitalBlocked?: boolean; batchBalance?: number; orderPatientType?: string; criticalAlerts?: CriticalAlertRow[] }>) {
    const { is_native } = usePage<PageProps>().props;
    const isDesktopApp = Boolean(is_native) || Boolean(typeof window !== 'undefined' && window.somaDesktop);
    const [selectedTests, setSelectedTests] = useState<number[]>(results.map(r => r.id));
    const [showingSignatureModal, setShowingSignatureModal] = useState(false);
    const [allVerified, setAllVerified] = useState(results.every(r => r.verified_at));
    const [showConfirmVerify, setShowConfirmVerify] = useState(false);
    const [ackAlert, setAckAlert] = useState<CriticalAlertRow | null>(null);
    const { data, setData, post, processing, errors } = useForm({
        signature: null as File | null,
    });
    const ackForm = useForm({
        notified_to: '',
        ack_note: '',
    });
    const openCriticalAlerts = (criticalAlerts || []).filter((a) => !a.acknowledged_at);
    const canAckCritical =
        userHasPermission(auth.user, 'results.critical.ack') || userHasPermission(auth.user, 'results.verify');

    const firstResult = results[0];
    const verifiedBy = firstResult.verified_by_user || firstResult.verifiedBy;
    const enteredBy =
        firstResult.enteredBy ||
        results.find((r) => r.enteredBy)?.enteredBy ||
        null;

    const resolveSignatoryMode = (deptName: string): 'single' | 'dual' => {
        const rules = lab?.signatory_rules;
        const defaultMode = rules?.default_mode === 'dual' ? 'dual' : 'single';
        if (!deptName || !rules?.departments?.length) return defaultMode;
        const match = rules.departments.find(
            (d) => d.name.toLowerCase() === deptName.toLowerCase(),
        );
        if (!match) return defaultMode;
        return match.mode === 'dual' ? 'dual' : 'single';
    };

    const qrRemoteUrl = `https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=${encodeURIComponent(
        `VALID RESULT\nOrder ID: ${order_number}\n${lab?.name || 'Global Diagnostics'}\n${lab?.address || ''}\n${lab?.phone || ''}`
    )}`;
    const [qrDataUrl, setQrDataUrl] = useState<string>(qrRemoteUrl);

    useEffect(() => {
        let cancelled = false;
        toQrDataUrl(qrRemoteUrl).then((url) => {
            if (!cancelled) setQrDataUrl(url);
        });
        return () => {
            cancelled = true;
        };
    }, [qrRemoteUrl]);

    const balanceDue = batchBalance || 0;
    const isWalkIn = orderPatientType === 'walk-in';
    
    const isRestrictedByBalance = isWalkIn && balanceDue > 0.01;
    const isRestrictedByHospital = hospitalBlocked;
    const isRestricted = isRestrictedByBalance || isRestrictedByHospital;

    const canDownload = !isRestricted && userHasPermission(auth.user, 'results.download');
    const canPrint = !isRestricted && userHasPermission(auth.user, 'results.print');
    const canEditResults = userHasPermission(auth.user, 'results.enter');
    const canVerifyResults = userHasPermission(auth.user, 'results.verify');
    const canUpdateOwnSignature = hasAnyPermission(auth.user, ['results.verify', 'results.enter']);

    const handleSignatureClick = () => {
        if (canUpdateOwnSignature) {
            setShowingSignatureModal(true);
        }
    };

    const handleSignatureSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('staff.update-signature', auth.user.id), {
            onSuccess: () => setShowingSignatureModal(false),
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const handleVerifyAll = async () => {
        setShowConfirmVerify(false);

        const unverified = results.filter(r => !r.verified_at);
        setAllVerified(true);
        try {
            await Promise.all(unverified.map(res => axios.post(route('test-results.verify', res.id))));
            router.reload({ preserveScroll: true } as any);
        } catch (error) {
            console.error("Failed to verify some results", error);
            setAllVerified(false);
        }
    };

    const handleToggleTest = (id: number) => {
        setSelectedTests(prev => 
            prev.includes(id) ? prev.filter(tid => tid !== id) : [...prev, id]
        );
    };

    const handleSelectAll = () => {
        if (selectedTests.length === results.length) {
            setSelectedTests([]);
        } else {
            setSelectedTests(results.map(r => r.id));
        }
    };

    const logPrintAction = async () => {
        try {
            await axios.post(route('test-results.log-print'), {
                order_number: order_number,
                result_id: firstResult.id
            });
        } catch (error) {
            console.error('Failed to log print action', error);
        }
    };

    const handleWhatsAppShare = async () => {
        // Desktop shares localhost URLs that recipients cannot open — use Download PDF instead.
        if (isDesktopApp) {
            window.alert('WhatsApp share needs the cloud app URL. On desktop, use Download PDF and attach the file in WhatsApp.');
            return;
        }

        const query = selectedTests.length !== results.length ? `?selected=${selectedTests.join(',')}` : '';
        const labName = lab?.name || auth.user?.lab?.name || 'Laboratory';

        let fileUrl = '';
        let fileName = `Lab_Report_${order_number.replace(/\//g, '-')}.zip`;

        try {
            // Create/overwrite zip in public/pdfs, then share the public link on WhatsApp.
            const zipResponse = await axios.get(route('test-results.zip', order_number) + query);
            if (!zipResponse.data?.url) {
                throw new Error(zipResponse.data?.error || 'Zip URL missing');
            }
            fileUrl = zipResponse.data.url;
            fileName = zipResponse.data.file_name || fileName;
        } catch (e) {
            console.error('Failed to prepare WhatsApp zip:', e);
            window.alert('Could not prepare the report file for WhatsApp. Please try Download PDF instead.');
            return;
        }

        const message =
            `🏥 *${labName}*\n` +
            `*Laboratory Result*\n\n` +
            `📎 File: ${fileName}\n` +
            `⬇️ Download report:\n${fileUrl}\n\n` +
            `_Sent from ${labName}_`;

        window.open(`https://wa.me/?text=${encodeURIComponent(message)}`, '_blank');
    };


    const handleDownload = async () => {
        await logPrintAction();
        const query = selectedTests.length !== results.length ? `?selected=${selectedTests.join(',')}` : '';
        window.open(route('test-results.pdf', order_number) + query, '_blank');
    };

    const handlePrint = async () => {
        await logPrintAction();

        // Desktop: Electron print with marginType none — no date/time/URL over letterhead.
        try {
            if (window.somaDesktop?.printWithoutHeaders) {
                await window.somaDesktop.printWithoutHeaders();
                return;
            }
        } catch (_) {
            // fall through to browser print
        }

        // Browser: print from an about:blank iframe so Chromium has no
        // somaxpert.com/test-results/... URL or page title to stamp as header/footer.
        const source = document.querySelector('.print-content') as HTMLElement | null;
        if (!source) {
            window.print();
            return;
        }

        const iframe = document.createElement('iframe');
        iframe.setAttribute('title', '');
        iframe.setAttribute('aria-hidden', 'true');
        // Must be a real layout box — 0×0/opacity:0 iframes often skip images (QR).
        Object.assign(iframe.style, {
            position: 'fixed',
            left: '0',
            top: '0',
            width: '210mm',
            height: '297mm',
            border: '0',
            opacity: '1',
            zIndex: '-1',
            pointerEvents: 'none',
        });
        document.body.appendChild(iframe);

        const idoc = iframe.contentDocument;
        const iwin = iframe.contentWindow;
        if (!idoc || !iwin) {
            document.body.removeChild(iframe);
            window.print();
            return;
        }

        idoc.open();
        idoc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title></title></head><body></body></html>');
        idoc.close();
        idoc.title = '';

        // Carry over app styles (Tailwind + inline print overrides)
        Array.from(document.querySelectorAll('link[rel="stylesheet"], style')).forEach((node) => {
            idoc.head.appendChild(node.cloneNode(true));
        });

        const killHeaders = idoc.createElement('style');
        killHeaders.textContent = `
            @page { size: A4 portrait; margin: 0; }
            @page {
                @top-left { content: none; }
                @top-center { content: none; }
                @top-right { content: none; }
                @bottom-left { content: none; }
                @bottom-center { content: none; }
                @bottom-right { content: none; }
            }
            html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }
            .result-print-qr, .result-print-qr img {
                display: block !important;
                visibility: visible !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .result-print-qr img { width: 56px !important; height: 56px !important; }
        `;
        idoc.head.appendChild(killHeaders);

        const clone = source.cloneNode(true) as HTMLElement;
        // about:blank resolves relative URLs incorrectly — make media absolute / prefer data URLs
        const absolutize = Array.from(clone.querySelectorAll<HTMLImageElement>('img')).map(async (el) => {
            const src = el.getAttribute('src');
            if (!src || src.startsWith('data:') || src.startsWith('blob:')) return;
            try {
                if (el.classList.contains('result-qr-img') || src.includes('qrserver.com') || src.includes('create-qr-code')) {
                    el.setAttribute('src', await toQrDataUrl(src));
                } else {
                    el.setAttribute('src', new URL(src, window.location.href).href);
                }
            } catch (_) {
                // ignore bad URLs
            }
        });
        await Promise.all(absolutize);
        idoc.body.appendChild(clone);

        const cleanup = () => {
            try {
                if (iframe.parentNode) document.body.removeChild(iframe);
            } catch (_) {
                // ignore
            }
        };

        iwin.addEventListener('afterprint', cleanup);

        const waitForImages = Promise.all(
            Array.from(idoc.images).map(
                (img) =>
                    img.complete
                        ? Promise.resolve()
                        : new Promise<void>((resolve) => {
                              img.onload = () => resolve();
                              img.onerror = () => resolve();
                              setTimeout(resolve, 2000);
                          })
            )
        );

        await waitForImages;
        try {
            iwin.focus();
            iwin.print();
        } catch (_) {
            window.print();
        }
        setTimeout(cleanup, 4000);
    };

    const calculateAge = (dobString?: string) => {
        if (!dobString) return 'N/A';
        const dob = new Date(dobString);
        const today = new Date();
        
        let years = today.getFullYear() - dob.getFullYear();
        let months = today.getMonth() - dob.getMonth();
        let days = today.getDate() - dob.getDate();

        if (days < 0) {
            months--;
            const previousMonth = new Date(today.getFullYear(), today.getMonth(), 0);
            days += previousMonth.getDate();
        }

        if (months < 0) {
            years--;
            months += 12;
        }

        let parts = [];
        if (years > 0) parts.push(`${years} Year${years > 1 ? 's' : ''}`);
        if (months > 0) parts.push(`${months} Month${months > 1 ? 's' : ''}`);
        if (days > 0 || (years === 0 && months === 0)) parts.push(`${days} Day${days !== 1 ? 's' : ''}`);

        if (years > 0) {
             return parts.slice(0, 2).join(', ');
        } else if (months > 0) {
             return parts.slice(0, 2).join(', ');
        }
        return parts.slice(0, 1).join(', ');
    };

    const age = firstResult.test_order?.patient?.age || calculateAge(firstResult.test_order?.patient?.date_of_birth);

    // QR Code — prefer embedded data URL so iframe/Electron print always shows it
    const renderQRCode = (_text: string) => {
        return (
            <div className="result-print-qr flex flex-col items-start px-2">
                <img
                    src={qrDataUrl || qrRemoteUrl}
                    alt="QR Code"
                    className="result-qr-img w-14 h-14 mb-1"
                    crossOrigin="anonymous"
                />
                <div className="text-[12px] uppercase font-bold text-black-900">Scan to Verify</div>
            </div>
        );
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight print:hidden">Test Result Details</h2>}
        >
            <Head title={`Result - ${order_number}`}>
                <link rel="preconnect" href="https://fonts.googleapis.com" />
                <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />
                <link href="https://fonts.googleapis.com/css2?family=Libre+Barcode+39+Extended&display=swap" rel="stylesheet" />
            </Head>

            <div className="py-12 bg-white min-h-screen print:py-0 print:m-0 print-content">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8 print:w-full print:max-w-none print:px-0">

                    {isRestrictedByBalance && (
                        <div className="mb-6 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg flex items-start gap-3 text-red-800 dark:text-red-400 print:hidden shadow-sm">
                            <AlertTriangle className="h-5 w-5 shrink-0 mt-0.5" />
                            <div>
                                <h3 className="font-bold text-base">Results Locked (Unpaid Balance)</h3>
                                <p className="text-sm mt-1 font-semibold">
                                    This patient is registered as a walk-in and has an outstanding balance of **{firstResult.test_order?.lab?.currency || '₦'}{balanceDue.toLocaleString()}**. 
                                    Results cannot be printed, downloaded, or shared until the balance is fully paid.
                                </p>
                            </div>
                        </div>
                    )}

                    {isRestrictedByHospital && (
                        <div className="mb-6 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg flex items-start gap-3 text-red-800 dark:text-red-400 print:hidden shadow-sm">
                            <AlertTriangle className="h-5 w-5 shrink-0 mt-0.5" />
                            <div>
                                <h3 className="font-bold text-base">Results Locked (Hospital Blocked)</h3>
                                <p className="text-sm mt-1 font-semibold">
                                    Access to these results is currently restricted by your lab administrator because the referring hospital is blocked.
                                </p>
                            </div>
                        </div>
                    )}

                    {isRestricted && (
                        <div className="hidden print:block text-center text-red-600 font-bold p-8 border-2 border-red-500 rounded-lg">
                            <h2 className="text-xl">RESULTS LOCKED</h2>
                            <p className="text-sm mt-2">
                                {isRestrictedByHospital ? 'Hospital access is restricted.' : 'Walk-in patient has an outstanding balance. Print/download disabled.'}
                            </p>
                        </div>
                    )}

                    {lab?.show_amended_indicator !== false && results.some((r) => r.is_amended) && (
                        <div className="mb-4 rounded-lg border-2 border-amber-500 bg-amber-50 px-4 py-3 text-amber-950 print:border print:border-black print:bg-white">
                            <p className="text-sm font-black uppercase tracking-wide">
                                Amended Report — Revision {Math.max(...results.map((r) => r.revision || 1))}
                            </p>
                            {results
                                .filter((r) => r.is_amended && r.amendment_reason)
                                .map((r) => (
                                    <p key={`amd-${r.id}`} className="mt-1 text-xs">
                                        <strong>{r.test_order?.test?.test_name}:</strong> {r.amendment_reason}
                                    </p>
                                ))}
                            <p className="mt-1 text-[11px] font-semibold">Previous values are retained in amendment history. Re-verify after changes.</p>
                        </div>
                    )}

                    {openCriticalAlerts.length > 0 && (
                        <div className="mb-6 p-4 bg-red-600 text-white rounded-lg print:hidden shadow-sm">
                            <div className="flex items-start gap-3">
                                <AlertTriangle className="h-5 w-5 shrink-0 mt-0.5" />
                                <div className="flex-1">
                                    <h3 className="font-bold text-base uppercase tracking-wide">Critical / Panic Value — Action Required</h3>
                                    <ul className="mt-2 space-y-2 text-sm">
                                        {openCriticalAlerts.map((alert) => (
                                            <li key={alert.id} className="flex flex-wrap items-center justify-between gap-2 bg-white/10 rounded px-3 py-2">
                                                <span>
                                                    <strong>{alert.analyte || alert.test_name}</strong>
                                                    {': '}
                                                    {alert.result_value} ({alert.flag === 'L' ? 'Critical Low' : 'Critical High'})
                                                </span>
                                                {canAckCritical && (
                                                    <button
                                                        type="button"
                                                        className="rounded bg-white px-2.5 py-1 text-xs font-bold text-red-700 hover:bg-red-50"
                                                        onClick={() => {
                                                            setAckAlert(alert);
                                                            ackForm.setData({ notified_to: '', ack_note: '' });
                                                            ackForm.clearErrors();
                                                        }}
                                                    >
                                                        Acknowledge
                                                    </button>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* BROWSER PRINT ONLY: Native Table Structure to Repeat Header/Footer Space Without Repeating Signatures */}
                    <table className="block print:table w-full border-none">
                        <thead className="hidden print:table-header-group border-none">
                            <tr className="border-none"><td className="border-none p-0">
                                <div style={{ height: `${lab?.web_margin_top || '1.80'}cm` }} className="w-full"></div>
                            </td></tr>
                        </thead>
                        <tfoot className="hidden print:table-footer-group border-none">
                            <tr className="border-none"><td className="border-none p-0 align-bottom relative">
                                <div style={{ height: `${lab?.web_margin_bottom || '4.5'}cm`, position: 'relative' }} className="w-full">
                                    <div style={{ position: 'absolute', bottom: '10px', right: '20px', fontSize: '8px', fontWeight: 'bold', color: '#000', backgroundColor: 'rgba(255,255,255,0.7)', padding: '2px 6px', borderRadius: '4px' }}>
                                        {order_number}
                                    </div>
                                </div>
                            </td></tr>
                        </tfoot>
                        <tbody className="block print:table-row-group border-none">
                            <tr className="block print:table-row border-none"><td className="block print:table-cell border-none p-0 print:px-[15mm]">
                                <div className="print-body-content">

                                    <div className="mb-6 flex justify-between items-center print:hidden">
                                        <div className="flex flex-wrap items-center gap-3">
                                            <Link
                                                href={route('test-results.index')}
                                                className="inline-flex items-center text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200"
                                            >
                                                <ArrowLeft className="h-4 w-4 mr-1" />
                                                Back to Results
                                            </Link>
                                            <Link
                                                href={route('test-results.standard', order_number)}
                                                className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700"
                                            >
                                                <FileSpreadsheet className="h-4 w-4" />
                                                Standard Report
                                            </Link>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {(!allVerified && (
                                                canEditResults
                                            )) && (
                                                <Link
                                                    href={route('test-orders.show-batch', order_number)}
                                                    className="inline-flex items-center px-3 py-1.5 border border-indigo-300 dark:border-indigo-700 text-sm font-bold text-indigo-700 dark:text-indigo-300 rounded hover:bg-indigo-50 dark:hover:bg-indigo-900/20"
                                                >
                                                    <Pencil className="h-3.5 w-3.5 mr-1" />
                                                    Edit Results
                                                </Link>
                                            )}
                                            {(!allVerified && !results.every(r => r.verified_at) && (
                                                canVerifyResults
                                            )) && (
                                                    <PrimaryButton
                                                        type="button"
                                                        onClick={() => setShowConfirmVerify(true)}
                                                        className="bg-green-600 hover:bg-green-700 dark:bg-green-600 dark:hover:bg-green-700"
                                                    >
                                                        <Check className="h-4 w-4 mr-2" />
                                                        Verify All
                                                    </PrimaryButton>
                                                )}
                                            {canUpdateOwnSignature && (
                                                <SecondaryButton
                                                    type="button"
                                                    onClick={handleSignatureClick}
                                                    title="Update your report signature"
                                                >
                                                    <Upload className="h-4 w-4 mr-2" />
                                                    Signature
                                                </SecondaryButton>
                                            )}
                                            {canPrint && (
                                                <SecondaryButton onClick={handlePrint} title="Print Report">
                                                    <Printer className="h-4 w-4" />
                                                </SecondaryButton>
                                            )}
                                            {canDownload && (
                                                <>
                                                    <SecondaryButton onClick={handleDownload} title="Download PDF">
                                                        <Download className="h-4 w-4 text-gray-700 dark:text-gray-200" strokeWidth={2.25} />
                                                    </SecondaryButton>
                                                    {!isDesktopApp && (
                                                        <button
                                                            type="button"
                                                            onClick={handleWhatsAppShare}
                                                            title="Share via WhatsApp"
                                                            className="inline-flex items-center gap-1.5 rounded-md border border-green-600 bg-green-600 px-3 py-2 text-xs font-semibold uppercase tracking-widest text-white shadow-sm hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
                                                        >
                                                            <Share2 className="h-4 w-4 shrink-0 text-white" />
                                                            <span>WhatsApp</span>
                                                        </button>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    </div>

                                    <div className="bg-white shadow-sm sm:rounded-lg overflow-hidden print:shadow-none print:rounded-none relative">
                                        {/* Header Image or Fallback */}
                                        <div className="bg-white p-0 print:hidden text-center mb-6">
                                            {lab?.header_url ? (
                                                <img src={lab.header_url} alt="Header" className="w-full max-h-48 object-contain" />
                                            ) : (
                                                <div className="text-center">
                                                    <h1 className="text-2xl font-bold text-blue-700">{lab?.name || 'GLOBAL DIAGNOSTICS'}</h1>
                                                    <p className="text-[12px] text-black-900 uppercase tracking-widest">Laboratory Diagnostic Report</p>
                                                </div>
                                            )}
                                        </div>

                                        <div className="p-8 pb-2 pt-[6px] flex flex-col min-h-[60vh] gap-8 print:p-2 print:space-y-4 print:min-h-0 print:block">

                                            {/* Header Info (Screen Only) */}
                                            <div className="print:hidden  flex justify-between items-start">
                                                <div>
                                                    <h1 className="text-xl font-bold text-black flex items-center">
                                                        <FileText className="mr-3 h-6 w-6 text-indigo-500" />
                                                        Patient Report
                                                    </h1>
                                                    <p className="mt-1 text-sm text-black">
                                                        Ref: <span className="font-mono font-medium">{order_number}</span>
                                                    </p>
                                                </div>
                                                <div className="text-right">
                                                    {results.every(r => r.verified_at) ? (
                                                        <div className="flex flex-col items-end">
                                                            <span className="flex items-center px-3 py-1 rounded-full text-sm font-bold bg-green-800 text-gray-100 dark:bg-green-900/200 dark:text-white-800">
                                                                <Shield className="h-3 w-3 mr-1" /> VERIFIED
                                                            </span>
                                                            <span className="text-sm text-white-900 mt-1">
                                                                {formatDate(new Date(Math.max(...results.map(r => new Date(r.verified_at!).getTime()))))}
                                                            </span>
                                                        </div>
                                                    ) : (
                                                        <span className="flex items-center px-3 py-1 rounded-full text-sm font-bold bg-gray-100 text-white-800 dark:bg-gray-900/30 dark:text-white-400">
                                                            <Activity className="h-3 w-3 mr-1" /> PRELIMINARY
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            {/* Patient & Order Details Grid */}
                                            <div className="grid grid-cols-2 gap-5 pb-2 pt-1 rounded-xl print:bg-white print:p-0">
                                                <div>
                                                    <div className="text-[12px] leading-relaxed text-black">
                                                        <div><strong>Patient Name:</strong> {firstResult.test_order?.patient?.first_name} {firstResult.test_order?.patient?.last_name}</div>
                                                        <div><strong>Patient ID:</strong> <span className="font-mono">{firstResult.test_order?.patient?.patient_id}</span></div>
                                                        <div><strong>Gender / Age:</strong> {firstResult.test_order?.patient?.sex || 'N/A'} / {age}</div>
                                                        <div><strong>Phone:</strong> {firstResult.test_order?.patient?.phone || 'N/A'}</div>
                                                        {firstResult.test_order?.patient_type === 'hmo' ? (
                                                            <>
                                                                <div><strong>HMO Name:</strong> {firstResult.test_order?.hmo?.name || 'N/A'}</div>
                                                                <div><strong>HMO Type:</strong> <span className="uppercase">{firstResult.test_order?.hmo?.type || 'N/A'}</span></div>
                                                            </>
                                                        ) : firstResult.test_order?.patient_type === 'referred' || firstResult.test_order?.hospital || firstResult.test_order?.doctor ? (
                                                            <>
                                                                {firstResult.test_order?.hospital && <div><strong>Ref. Hospital:</strong> {firstResult.test_order.hospital.name}</div>}
                                                                {firstResult.test_order?.doctor && <div><strong>Ref. Dr.:</strong> {firstResult.test_order.doctor.name}</div>}
                                                            </>
                                                        ) : (
                                                            <div><strong>Patient Type:</strong> Walk-in</div>
                                                        )}
                                                    </div>
                                                </div>
                                                <div>
                                                    <div className="text-[12px] leading-relaxed text-black">
                                                        <div><strong>Order Number:</strong> <span className="font-mono">{order_number}</span></div>
                                                        <div><strong>Sample Type:</strong> {firstResult.test_order?.sample_type || 'N/A'}</div>
                                                        <div><strong>Date Ordered:</strong> {formatDate(firstResult.test_order.ordered_at)}</div>
                                                        <div><strong>Report Date:</strong> {firstResult.printed_at ? formatDate(firstResult.printed_at) : formatDate(new Date())}</div>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Results Table */}
                                            <div className="overflow-hidden">
                                                <div className="flex justify-between items-center mb-4 print:hidden">
                                                    <h1 className="text-center text-[20px] font-bold mb-0">Laboratory Report</h1>
                                                    <label className="flex items-center text-sm cursor-pointer hover:bg-gray-50 px-2 py-1 rounded">
                                                        <input 
                                                            type="checkbox" 
                                                            className="mr-2 rounded text-indigo-600 focus:ring-indigo-500" 
                                                            checked={selectedTests.length === results.length} 
                                                            onChange={handleSelectAll} 
                                                        />
                                                        Select All
                                                    </label>
                                                </div>
                                                <h1 className="hidden print:block text-center text-[20px] font-bold mb-4">Laboratory Report</h1>
                                                <table className="min-w-full result-table table-fixed break-words">
                                                    <colgroup>
                                                        <col style={{ width: '33.33%' }} />
                                                        <col style={{ width: '33.33%' }} />
                                                        <col style={{ width: '33.33%' }} />
                                                    </colgroup>
                                                    <thead>
                                                        <tr className="bg-white">
                                                            <th className="py-2 pr-6 text-left text-[12px] font-bold text-black uppercase tracking-widest group-header break-words">Test Parameter</th>
                                                            <th className="px-6 py-2 text-left text-[12px] font-bold text-black uppercase tracking-widest group-header break-words">Result</th>
                                                            <th className="px-6 py-2 text-right text-[12px] font-bold text-black uppercase tracking-widest group-header break-words">Ref Value/Unit</th>
                                                        </tr>
                                                    </thead>
                                                        {results.map((res) => {
                                                            const isChildTest = !!res.test_order?.test?.parent_id;
                                                            const isSelected = selectedTests.includes(res.id);
                                                            return (
                                                                <tbody key={res.id} className={`bg-white ${!isSelected ? 'print:hidden opacity-50' : ''}`}>
                                                                    <tr className={isChildTest ? 'bg-white' : 'bg-white'}>
                                                                        <td className={`py-2 pr-6 whitespace-normal break-words text-[14px] uppercase ${isChildTest
                                                                                ? 'font-bold text-black italic'
                                                                                : 'font-bold text-black'
                                                                            }`}>
                                                                            <div className="flex items-center gap-2">
                                                                                <input 
                                                                                    type="checkbox" 
                                                                                    className="print:hidden rounded text-indigo-600 focus:ring-indigo-500"
                                                                                    checked={isSelected}
                                                                                    onChange={() => handleToggleTest(res.id)}
                                                                                />
                                                                                {res.test_order?.test?.test_name}
                                                                            </div>
                                                                        </td>
                                                                        <td className={`px-6 py-2 whitespace-pre-wrap break-words text-[14px] font-bold text-left ${res.is_abnormal ? 'text-red-600' : 'text-black'}`}>
                                                                            <div className="flex items-center justify-start gap-2">
                                                                                {res.result_value?.replace(/ \((High|Low)\)/, '') || ''}

                                                                                {res.is_critical && (
                                                                                    <span className="inline-flex items-center rounded bg-red-700 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wide text-white">
                                                                                        Critical
                                                                                    </span>
                                                                                )}
                                                                                {res.is_abnormal && (
                                                                                    <span className="flex h-5 w-5 items-center justify-center rounded-full bg-red-100 text-xs font-black text-red-700 animate-pulse">
                                                                                        {res.result_value?.includes('(High)') ? 'H' : res.result_value?.includes('(Low)') ? 'L' : '!'}
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        </td>
                                                                        <td className="px-6 py-2 whitespace-normal break-words text-[14px] font-bold text-black text-right">
                                                                            {res.reference_range || ''} {res.units || ''}
                                                                        </td>
                                                                    </tr>
                                                                    {(() => {
                                                                        let lastSubName = '';
                                                                        const subresultsObj = res.subtest_results && typeof res.subtest_results === 'object' ? res.subtest_results : {};
                                                                        const definitions: any[] = res.test_order?.test?.subtest_definitions || [];
                                                                        const selectedSubtests: string[] = res.test_order?.selected_subtests || [];

                                                                        const orderedEntries: { key: string, sub: any }[] = [];

                                                                        // Use definition arrays to establish strict ordering to combat JS integer-key string sorting
                                                                        if (selectedSubtests && selectedSubtests.length > 0) {
                                                                            selectedSubtests.forEach(defKey => {
                                                                                const key = String(defKey);
                                                                                if (subresultsObj[key]) {
                                                                                    orderedEntries.push({ key, sub: subresultsObj[key] });
                                                                                }
                                                                            });
                                                                        } else if (definitions && definitions.length > 0) {
                                                                            definitions.forEach(def => {
                                                                                const key = String(def.id || def.name || def.investigation);
                                                                                if (subresultsObj[key]) {
                                                                                    orderedEntries.push({ key, sub: subresultsObj[key] });
                                                                                }
                                                                            });
                                                                        }

                                                                        // Loop again to catch extras
                                                                        Object.keys(subresultsObj).forEach(key => {
                                                                            if (!orderedEntries.find(e => e.key === key)) {
                                                                                orderedEntries.push({ key, sub: subresultsObj[key] });
                                                                            }
                                                                        });

                                                                        return orderedEntries.map(({ key, sub }, idx: number) => {
                                                                            const currentName = sub.name || sub.investigation || '';
                                                                            const displayName = currentName === lastSubName ? '' : currentName;
                                                                            lastSubName = currentName;

                                                                            return (
                                                                                <React.Fragment key={`${res.id}-sub-${key}`}>
                                                                                    <tr className="border-none">
                                                                                        <td className="py-1 pr-6 text-[14px] font-bold text-black italic whitespace-normal break-words">
                                                                                            {displayName}
                                                                                        </td>
                                                                                        <td className={`px-6 py-1 text-[14px] font-bold whitespace-pre-wrap break-words text-left ${sub.is_abnormal ? 'text-red-600' : 'text-black'}`}>
                                                                                            {sub.value}
                                                                                        </td>
                                                                                        <td className="px-6 py-1 text-[14px] font-semibold text-black text-right whitespace-normal break-words">
                                                                                            {sub.reference_range || sub.reference_value || ''} {sub.units || ''}
                                                                                        </td>
                                                                                    </tr>
                                                                                    {sub.additional_ranges?.map((ar: any, i: number) => (
                                                                                        <tr key={`${res.id}-sub-${key}-ar-${i}`} className="border-none">
                                                                                            <td className="py-1 pr-6 text-[14px]"></td>
                                                                                            <td></td>
                                                                                            <td className="px-6 py-1 text-[14px] text-black text-right whitespace-normal break-words">
                                                                                                {ar.range || ar.reference_range || ''} {ar.units || ''}
                                                                                            </td>
                                                                                        </tr>
                                                                                    ))}
                                                                                    {sub.child_results?.map((child: any, i: number) => (
                                                                                        <tr key={`${res.id}-sub-${key}-child-${i}`} className="border-none">
                                                                                            <td className="py-1 pr-6 text-[14px] text-black italic"></td>
                                                                                            <td className={`px-6 py-1 text-[14px] font-bold whitespace-pre-wrap break-words text-left ${child.is_abnormal ? 'text-red-600' : 'text-black'}`}>
                                                                                                {child.value}
                                                                                            </td>
                                                                                            <td className="px-6 py-1 text-[14px] font-semibold text-black text-right whitespace-normal break-words">
                                                                                                {child.reference_range || child.reference_value || ''} {child.units || ''}
                                                                                            </td>
                                                                                        </tr>
                                                                                    ))}
                                                                                </React.Fragment>
                                                                            );
                                                                        });
                                                                    })()}
                                                                    {res.culture_isolates && Array.isArray(res.culture_isolates) && res.culture_isolates.length > 0 && (() => {
                                                                        const isolates: any[] = [];
                                                                        const seen = new Set<string>();
                                                                        res.culture_isolates.forEach((s: any) => {
                                                                            const label = s.name || s.isolate_name || '';
                                                                            const val = s.parasite_name || '';
                                                                            const key = `${label}[${val}]`;
                                                                            if (label && !seen.has(key)) {
                                                                                seen.add(key);
                                                                                isolates.push({ label, val });
                                                                            }
                                                                        });
                                                                        if (isolates.length === 0) return null;
                                                                        return (
                                                                            <tr className="border-none">
                                                                                <td className="py-2 pr-6 text-[14px] font-bold italic text-black uppercase align-top">Culture Isolate</td>
                                                                                <td className="px-6 py-2 text-[14px] font-bold italic text-black text-left whitespace-pre-wrap break-words align-top">
                                                                                    {isolates.map((s, i) => (
                                                                                        <div key={i}>
                                                                                            {s.label}{s.val ? ` (${s.val})` : ''}
                                                                                        </div>
                                                                                    ))}
                                                                                </td>
                                                                                <td></td>
                                                                            </tr>
                                                                        );
                                                                    })()}
                                                                    {res.sensitivities && Array.isArray(res.sensitivities) && res.sensitivities.length > 0 && (() => {
                                                                        const testSensitivities: any[] = [];
                                                                        const testSeen = new Set<string>();
                                                                        res.sensitivities.forEach((s: any) => {
                                                                            const label = s.name || s.sensitivity_name || '';
                                                                            const val = s.type === 'number'
                                                                                ? (parseInt(s.value) === 0 ? 'R' : '+'.repeat(Math.max(0, parseInt(s.value) || 0)))
                                                                                : (s.value || '');
                                                                            const key = `${label}[${val}]`;
                                                                            if (label && !testSeen.has(key)) {
                                                                                testSeen.add(key);
                                                                                testSensitivities.push({ label, val });
                                                                            }
                                                                        });
                                                                        if (testSensitivities.length === 0) return null;
                                                                        return (
                                                                            <tr className="border-none">
                                                                                <td className="py-2 pr-6 text-[14px] font-bold text-black uppercase align-top whitespace-normal break-words">Sensitivity</td>
                                                                                <td className="px-6 py-2 text-[14px] font-bold text-black text-left whitespace-pre-wrap break-words align-top">
                                                                                    {testSensitivities.map((s, i) => (
                                                                                        <span key={i}>
                                                                                            {s.label}[{s.val}]{i < testSensitivities.length - 1 ? ', ' : ''}
                                                                                        </span>
                                                                                    ))}
                                                                                </td>
                                                                                <td></td>
                                                                            </tr>
                                                                        );
                                                                    })()}
                                                                </tbody>
                                                            );
                                                        })}

                                                </table>
                                            </div>

                                            {/* Notes and Comments */}
                                            <div className="space-y-4 pt-4 border-t border-dashed border-gray-200">
                                                {results.map((res) => {
                                                    if (!res.notes) return null;
                                                    const isSelected = selectedTests.includes(res.id);
                                                    return (
                                                        <div key={`note-${res.id}`} className={`py-2 ${!isSelected ? 'print:hidden opacity-50' : ''}`}>
                                                            <SafeHtml
                                                                className="text-[12px] text-black prose max-w-none prose-sm [&_*]:!text-black"
                                                                html={res.notes || ''}
                                                            />
                                                        </div>
                                                    );
                                                })}
                                            </div>

                                            {/* Signatures */}
                                            {/* Unified Signature for Print - Normal Flow (Prints Once on Last Page) */}
                                            <div className="hidden print:block w-full pt-8 mt-8 pb-4" style={{ pageBreakInside: 'avoid' }}>
                                                {/* Copy of signature and QR Code section */}
                                                {(() => {
                                                    const deptRaw = firstResult.test_order?.test?.department || '';
                                                    const dept = deptRaw.toLowerCase();
                                                    const cat = (firstResult.test_order?.test as any)?.category?.name?.toLowerCase() || '';
                                                    const mode = resolveSignatoryMode(deptRaw);
                                                    // Show dual pad whenever lab mode is dual and verified.
                                                    // Analysed slot uses enteredBy when present.
                                                    const useDual = mode === 'dual' && !!verifiedBy;

                                                    let shouldHideSignatureBlock = false;
                                                    if (lab?.hidden_signature_departments && Array.isArray(lab.hidden_signature_departments)) {
                                                        const rule = lab.hidden_signature_departments.find(
                                                            (d: any) => d.name.toLowerCase() === dept
                                                        );
                                                        if (rule) {
                                                            if (rule.hide_when_verified) {
                                                                shouldHideSignatureBlock = true;
                                                            } else {
                                                                shouldHideSignatureBlock = !verifiedBy;
                                                            }
                                                        }
                                                    }

                                                    const direction = dept.includes('x-ray') || dept.includes('radiology') || dept.includes('scan') || cat.includes('radiology') || cat.includes('x-ray') ? 'flex-row-reverse' : 'flex-row';

                                                    const padSrc = lab?.signature_pad_url || '/signature-pad.svg';
                                                    const verifiedAtDates = results
                                                        .map((r) => r.verified_at)
                                                        .filter(Boolean)
                                                        .map((d) => new Date(d as string).getTime());
                                                    const verifiedDateLabel =
                                                        verifiedAtDates.length > 0
                                                            ? formatDate(new Date(Math.max(...verifiedAtDates)))
                                                            : null;

                                                    const renderInk = (
                                                        user: { first_name: string; last_name: string; signature_path?: string } | null | undefined,
                                                        heightClass: string,
                                                    ) => {
                                                        if (!user) return null;
                                                        const name = `${user.first_name} ${user.last_name}`;
                                                        if (user.signature_path) {
                                                            return (
                                                                <img
                                                                    src={`/storage/${user.signature_path}`}
                                                                    alt=""
                                                                    className={`${heightClass} max-w-[140px] object-contain`}
                                                                />
                                                            );
                                                        }
                                                        return <span className="font-script text-sm text-black">{name}</span>;
                                                    };

                                                    return (
                                                        <div className={`mb-2 flex w-full items-end justify-between pt-2 ${direction}`}>
                                                            <div className="text-left space-y-1">
                                                                {renderQRCode(order_number)}
                                                            </div>

                                                            {!shouldHideSignatureBlock && (
                                                                <div className={`flex flex-col items-end ${useDual ? 'mr-14' : '-mr-7'}`}>
                                                                    {useDual ? (
                                                                        /* Dual pad: layers sit on SVG lines (40% / 56% / 72%) */
                                                                        <div
                                                                            className="relative w-[196px] overflow-hidden"
                                                                            style={{ aspectRatio: '280 / 100' }}
                                                                        >
                                                                            <img
                                                                                src={padSrc}
                                                                                alt=""
                                                                                className="absolute inset-0 h-full w-full object-fill pointer-events-none"
                                                                            />
                                                                            <div className="absolute left-6 right-1 top-[18%] z-10 flex h-[22%] items-end justify-center leading-none translate-x-2">
                                                                                {renderInk(enteredBy, 'h-6')}
                                                                            </div>
                                                                            <div className="absolute left-6 right-1 top-[40%] z-10 flex h-[16%] items-end justify-center leading-none translate-x-2">
                                                                                {renderInk(verifiedBy, 'h-6')}
                                                                            </div>
                                                                            {verifiedDateLabel && (
                                                                                <p className="absolute left-6 right-1 top-[68%] z-10 flex h-[18%] items-center justify-center text-center text-[8px] font-semibold leading-none text-black tracking-wide translate-x-2">
                                                                                    {verifiedDateLabel}
                                                                                </p>
                                                                            )}
                                                                        </div>
                                                                    ) : verifiedBy ? (
                                                                        <>
                                                                            {/* Single: further right, clears footer — no pad/underline */}
                                                                            <div className="flex w-[180px] justify-center px-1 pb-1">
                                                                                {renderInk(verifiedBy, 'h-14')}
                                                                            </div>
                                                                            <p className="text-[10px] uppercase font-bold text-black pt-1 px-1 inline-block">
                                                                                Med. Lab. Scientist.
                                                                            </p>
                                                                            {verifiedDateLabel && (
                                                                                <p className="mt-1 text-[10px] font-semibold text-black tracking-wide">
                                                                                    Date Verified: {verifiedDateLabel}
                                                                                </p>
                                                                            )}
                                                                        </>
                                                                    ) : (
                                                                        <div className="w-48 text-center">
                                                                            <p className="text-xs uppercase font-bold text-black pt-1 px-2 inline-block">
                                                                                MED. LAB. SCIENTIST.
                                                                            </p>
                                                                            {verifiedDateLabel && (
                                                                                <p className="mt-1 text-[10px] font-semibold text-black tracking-wide">
                                                                                    Date Verified: {verifiedDateLabel}
                                                                                </p>
                                                                            )}
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            )}
                                                        </div>
                                                    );
                                                })()}
                                            </div>
                                        </div>

                                        {/* Lab Footer for WEB view only */}
                                        <div className="mt-8 print:hidden relative inline-block w-full">
                                            {lab?.footer_url ? (
                                                <>
                                                    <img src={lab.footer_url} alt="Footer" className="w-full max-h-48 object-contain" />
                                                    <div className="absolute bottom-2 right-4 text-xs font-bold text-black bg-white/70 px-2 py-1 rounded shadow-sm">
                                                        {order_number}
                                                    </div>
                                                </>
                                            ) : (
                                                <div className="text-center text-xs text-black">
                                                    <p>{lab?.name || 'Global Diagnostics'} | {lab?.address}</p>
                                                    <p className="mt-1 font-bold text-black">ID: {order_number}</p>
                                                </div>
                                            )}
                                        </div>

                                    </div>

                                </div>
                            </td></tr>
                        </tbody>
                    </table>
                    {/* END Native Table Structure */}

                </div>
            </div>

            {/* Signature Upload Modal */}
            <Modal show={showingSignatureModal} onClose={() => setShowingSignatureModal(false)}>
                <div className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4 flex items-center">
                        <Upload className="mr-2 h-5 w-5 text-indigo-500" />
                        Update Digital Signature
                    </h2>

                    <form onSubmit={handleSignatureSubmit} className="space-y-4">
                        <div className="bg-indigo-50 dark:bg-indigo-900/10 p-4 rounded-lg border border-indigo-100 dark:border-indigo-900/30 mb-4">
                            <p className="text-sm text-indigo-700 dark:text-indigo-300">
                                This signature appears on lab reports you enter or verify. Use a clear signature on a white or transparent background.
                            </p>
                        </div>

                        <div>
                            <InputLabel htmlFor="signature" value="Select Signature Image" />
                            <input
                                id="signature"
                                type="file"
                                className="mt-1 block w-full text-sm text-black-900 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"
                                onChange={(e) => setData('signature', e.target.files ? e.target.files[0] : null)}
                                accept="image/png,image/jpeg,image/jpg,image/webp,image/gif"
                                required
                            />
                            <InputError message={errors.signature} className="mt-2" />
                        </div>

                        <div className="mt-6 flex justify-end gap-3">
                            <SecondaryButton onClick={() => setShowingSignatureModal(false)}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={processing}>
                                {processing ? 'Uploading...' : 'Upload Signature'}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>

            {/* Critical Value Acknowledgement */}
            <Modal show={!!ackAlert} onClose={() => setAckAlert(null)}>
                <div className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100 mb-2 flex items-center">
                        <AlertTriangle className="mr-2 h-5 w-5 text-red-600" />
                        Acknowledge Critical Value
                    </h2>
                    {ackAlert && (
                        <p className="text-sm text-gray-600 dark:text-gray-400 mb-4">
                            <strong>{ackAlert.analyte || ackAlert.test_name}</strong>: {ackAlert.result_value}{' '}
                            ({ackAlert.flag === 'L' ? 'Critical Low' : 'Critical High'})
                        </p>
                    )}
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (!ackAlert) return;
                            ackForm.post(route('critical-alerts.acknowledge', ackAlert.id), {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setAckAlert(null);
                                    ackForm.reset();
                                },
                            });
                        }}
                    >
                        <div>
                            <InputLabel htmlFor="notified_to" value="Clinician / Person Notified" />
                            <input
                                id="notified_to"
                                className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300"
                                value={ackForm.data.notified_to}
                                onChange={(e) => ackForm.setData('notified_to', e.target.value)}
                                required
                                placeholder="Name / phone / role"
                            />
                            <InputError message={ackForm.errors.notified_to} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="ack_note" value="Note (optional)" />
                            <textarea
                                id="ack_note"
                                className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300"
                                rows={3}
                                value={ackForm.data.ack_note}
                                onChange={(e) => ackForm.setData('ack_note', e.target.value)}
                                placeholder="Read-back, time called, instructions…"
                            />
                            <InputError message={ackForm.errors.ack_note} className="mt-2" />
                        </div>
                        <div className="flex justify-end gap-3">
                            <SecondaryButton type="button" onClick={() => setAckAlert(null)}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={ackForm.processing} className="bg-red-600 hover:bg-red-700">
                                {ackForm.processing ? 'Saving…' : 'Confirm Acknowledgement'}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>

            {/* Verify Confirmation Modal */}
            <Modal show={showConfirmVerify} onClose={() => setShowConfirmVerify(false)}>
                <div className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4 flex items-center">
                        <CheckCircle className="mr-2 h-5 w-5 text-green-500" />
                        Confirm Verification
                    </h2>
                    <p className="text-sm text-gray-600 dark:text-gray-400 mb-6">
                        Are you sure you want to verify all results in this report?
                    </p>
                    <div className="flex justify-end gap-3">
                        <SecondaryButton type="button" onClick={() => setShowConfirmVerify(false)}>
                            Cancel
                        </SecondaryButton>
                        <PrimaryButton type="button" onClick={handleVerifyAll} className="bg-green-600 hover:bg-green-700 dark:bg-green-600 dark:hover:bg-green-700">
                            Yes, Verify All
                        </PrimaryButton>
                    </div>
                </div>
            </Modal>

            {/* Print Styles Override */}
            <style>{`
                .print-body-content, .print-body-content * {
                    color: #000 !important;
                }
                .print-body-content .text-red-600,
                .print-body-content .abnormal {
                    color: #dc2626 !important;
                }

                @page {
                    size: A4 portrait;
                    margin: 0;
                }
                @page {
                    @top-left { content: none; }
                    @top-center { content: none; }
                    @top-right { content: none; }
                    @bottom-left { content: none; }
                    @bottom-center { content: none; }
                    @bottom-right { content: none; }
                }

                @media print {
                    /* Force hide ALL browser-generated headers/footers and keep root canvas pure white */
                    html, html.dark, body, html.dark body, #app, #app > div, main {
                        background: #ffffff !important;
                        background-color: #ffffff !important;
                        background-image: none !important;
                        color-scheme: light !important;
                    }
                    html {
                        margin: 0 !important;
                        padding: 0 !important;
                        width: 100% !important;
                        min-width: 100% !important;
                        overflow: visible !important;
                    }
                    body {
                        margin: 0 !important;
                        padding: 0 !important;
                        width: 100% !important;
                        min-width: 100% !important;
                        overflow: visible !important;
                        background: #ffffff !important;
                        -webkit-print-color-adjust: exact !important; 
                        print-color-adjust: exact !important; 
                        color-adjust: exact !important;
                        line-height: 1.4 !important;
                        font-family: 'Helvetica', 'Arial', sans-serif !important;
                        font-size: 11px !important;
                    }
                    ::-webkit-scrollbar {
                        display: none !important;
                        width: 0 !important;
                        height: 0 !important;
                    }
                    .print-body-content table td, 
                    .print-body-content table th {
                        font-size: 11px !important;
                        line-height: 1.4 !important;
                        padding-top: 3px !important;
                        padding-bottom: 3px !important;
                    }
                    .print-body-content table th,
                    .print-body-content table td.px-6.py-2,
                    .print-body-content table td.py-2.pr-6 {
                        padding-top: 6px !important;
                        padding-bottom: 6px !important;
                    }
                    .print-body-content h1 {
                        font-size: 14px !important;
                        text-transform: uppercase !important;
                        border-bottom: 1px solid #e5e7eb !important;
                        padding-bottom: 5px !important;
                        margin-bottom: 5px !important;
                    }
                    .print-body-content .grid {
                        display: table !important;
                        width: 100% !important;
                        gap: 0 !important;
                    }
                    .print-body-content .grid > div {
                        display: table-cell !important;
                        width: 50% !important;
                        padding: 4px 0 !important;
                        line-height: 1.5 !important;
                    }
                    /* Use repeating table groups for header/footer space. No padding needed on wrapper. */
                    .print-content {
                        padding: 0 !important;
                        margin: 0 !important;
                        width: 100% !important;
                        max-width: none !important;
                        position: relative !important;
                        background: #ffffff !important;
                        background-color: #ffffff !important;
                        color: #000 !important;
                    }
                    .print-body-content {
                        width: 100% !important;
                    }
                    .print-content * {
                        color: #000 !important;
                    }
                    .print-content .text-red-600, .print-content .abnormal {
                        color: #dc2626 !important; /* Keep abnormal red as requested previously, or black if user wants EVERYTHING black? User said "all the result data(labels and text) black". Let's use black. */
                    }
                    .print-content * {
                        color: #000 !important;
                    }
                     /* Hide navigation, buttons, footer, and all non-print elements */
                    nav, header, footer, button, .print\:hidden, aside,
                    #app > div > nav, #app > header,
                    [role="navigation"] { 
                        display: none !important; 
                    }
                    .print\:block { display: block !important; }
                    .result-print-qr,
                    .result-print-qr img {
                        display: block !important;
                        visibility: visible !important;
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                    .result-print-qr img {
                        width: 56px !important;
                        height: 56px !important;
                        max-width: 56px !important;
                    }
                    .bg-white { background-color: #ffffff !important; }
                    .min-h-screen { min-height: 0 !important; height: auto !important; }

                    ${isRestricted ? `
                    .print-body-content, thead, tfoot {
                        display: none !important;
                    }
                    .print-blocked {
                        display: block !important;
                    }
                    ` : ''}

                    /* Remove ALL table borders for print */
                    table, th, td, tr, thead, tbody, .overflow-hidden, .bg-white {
                        border: none !important;
                        border-bottom: none !important;
                        border-top: none !important;
                        border-left: none !important;
                        border-right: none !important;
                        border-width: 0 !important;
                        box-shadow: none !important;
                        border-collapse: collapse !important;
                        --tw-ring-offset-shadow: 0 0 #0000 !important;
                        --tw-ring-shadow: 0 0 #0000 !important;
                        --tw-shadow: 0 0 #0000 !important;
                    }
                    .border-t, .border-b, .border-l, .border-r, .border, .divide-y > * {
                         border: none !important;
                         border-width: 0 !important;
                    }
                    
                    /* Ensure signature and footer are clear */
                    .pt-12.mt-12, .dark\:border-gray-700 {
                        border: none !important;
                        border-top-width: 0 !important;
                    }
                    
                    /* Barcode Visibility */
                    .barcode-font {
                        display: block !important;
                        visibility: visible !important;
                    }
                    
                    /* Signature and QR Code pinning for Print */
                    .print-signature-footer {
                        position: absolute !important;
                        bottom: 1.5cm !important;
                        left: 1.2cm !important;
                        right: 1.2cm !important;
                        border-top: none !important;
                        padding-top: 10px !important;
                        width: calc(100% - 2.4cm) !important;
                        display: flex !important;
                        align-items: center !important;
                        justify-content: space-between !important;
                    }
                    .print-invisible {
                        visibility: hidden !important;
                    }
                }
                
                @import url('https://fonts.googleapis.com/css2?family=Libre+Barcode+39+Extended&display=swap');
                
                .barcode-font {
                    font-family: 'Libre Barcode 39 Extended', cursive !important;
                    text-transform: uppercase;
                }
            `}</style>
        </AuthenticatedLayout>
    );
}
