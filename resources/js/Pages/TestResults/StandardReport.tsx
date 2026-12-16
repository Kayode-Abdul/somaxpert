import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { ArrowLeft, Printer, Download, FileSpreadsheet, LayoutTemplate, AlertTriangle, Share2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { formatDate } from '@/Utils/dateUtils';
import { hasPermission as userHasPermission } from '@/Utils/permissions';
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
        // fall through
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
    web_margin_top?: string;
    web_margin_bottom?: string;
    hidden_signature_departments?: Array<{ name: string; hide_when_verified: boolean }>;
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
    result_value: string;
    reference_range: string | null;
    units: string | null;
    is_abnormal: boolean;
    is_critical?: boolean;
    is_amended?: boolean;
    revision?: number;
    amendment_reason?: string | null;
    notes: string | null;
    verified_at: string | null;
    subtest_results: any;
    sensitivities?: any[];
    culture_isolates?: any[];
    printed_at?: string | null;
    test_order: {
        ordered_at: string;
        sample_type?: string;
        patient_type?: string;
        hmo?: { id: number; name: string; type?: string };
        patient: {
            patient_id: string;
            first_name: string;
            last_name: string;
            sex?: string;
            date_of_birth?: string;
            phone?: string;
            age?: number;
        };
        test: {
            test_name: string;
            test_code?: string;
            department?: string;
            parent_id?: number | null;
            subtest_definitions?: any[];
            category?: { id: number; name: string };
        };
        hospital?: { id: number; name: string };
        doctor?: { id: number; name: string };
        selected_subtests?: string[];
        lab?: Lab;
    };
    verifiedBy?: {
        id: number;
        first_name: string;
        last_name: string;
        signature_path?: string;
    };
    verified_by_user?: {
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

function abnormalFlag(resultValue?: string | null, isAbnormal?: boolean): string {
    if (!isAbnormal) return '';
    if (resultValue?.includes('(High)')) return 'H';
    if (resultValue?.includes('(Low)')) return 'L';
    return '*';
}

function cleanResultValue(value?: string | null): string {
    return (value || '').replace(/ \((High|Low)\)/, '');
}

function orderedSubEntries(res: TestResult): { key: string; sub: any }[] {
    const subresultsObj = res.subtest_results && typeof res.subtest_results === 'object' ? res.subtest_results : {};
    const definitions: any[] = res.test_order?.test?.subtest_definitions || [];
    const selectedSubtests: string[] = res.test_order?.selected_subtests || [];
    const orderedEntries: { key: string; sub: any }[] = [];

    if (selectedSubtests.length > 0) {
        selectedSubtests.forEach((defKey) => {
            const key = String(defKey);
            if (subresultsObj[key]) orderedEntries.push({ key, sub: subresultsObj[key] });
        });
    } else if (definitions.length > 0) {
        definitions.forEach((def) => {
            const key = String(def.id || def.name || def.investigation);
            if (subresultsObj[key]) orderedEntries.push({ key, sub: subresultsObj[key] });
        });
    }

    Object.keys(subresultsObj).forEach((key) => {
        if (!orderedEntries.find((e) => e.key === key)) {
            orderedEntries.push({ key, sub: subresultsObj[key] });
        }
    });

    return orderedEntries;
}

interface CriticalAlertRow {
    id: number;
    test_name?: string | null;
    analyte?: string | null;
    result_value: string;
    flag: string;
    acknowledged_at?: string | null;
}

export default function StandardReport({
    auth,
    results,
    lab,
    order_number,
    hospitalBlocked,
    batchBalance,
    orderPatientType,
    criticalAlerts = [],
}: PageProps<{
    results: TestResult[];
    lab?: Lab;
    order_number: string;
    hospitalBlocked?: boolean;
    batchBalance?: number;
    orderPatientType?: string;
    criticalAlerts?: CriticalAlertRow[];
}>) {
    const { is_native } = usePage<PageProps>().props;
    const isDesktopApp = Boolean(is_native) || Boolean(typeof window !== 'undefined' && window.somaDesktop);
    const firstResult = results[0];
    const verifiedBy = firstResult.verified_by_user || firstResult.verifiedBy;
    const enteredBy = firstResult.enteredBy || results.find((r) => r.enteredBy)?.enteredBy || null;
    const openCriticalAlerts = (criticalAlerts || []).filter((a) => !a.acknowledged_at);
    const [ackAlert, setAckAlert] = useState<CriticalAlertRow | null>(null);
    const ackForm = useForm({ notified_to: '', ack_note: '' });
    const canAckCritical =
        userHasPermission(auth.user, 'results.critical.ack') || userHasPermission(auth.user, 'results.verify');

    const balanceDue = batchBalance || 0;
    const isWalkIn = orderPatientType === 'walk-in';
    const isRestrictedByBalance = isWalkIn && balanceDue > 0.01;
    const isRestrictedByHospital = !!hospitalBlocked;
    const isRestricted = isRestrictedByBalance || isRestrictedByHospital;

    const canDownload =
        !isRestricted && userHasPermission(auth.user, 'results.download');
    const canPrint =
        !isRestricted && userHasPermission(auth.user, 'results.print');

    const qrRemoteUrl = `https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=${encodeURIComponent(
        `VALID RESULT\nOrder ID: ${order_number}\n${lab?.name || 'Global Diagnostics'}\n${lab?.address || ''}\n${lab?.phone || ''}`,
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

    const calculateAge = (dobString?: string) => {
        if (!dobString) return 'N/A';
        const dob = new Date(dobString);
        const today = new Date();
        let years = today.getFullYear() - dob.getFullYear();
        let months = today.getMonth() - dob.getMonth();
        let days = today.getDate() - dob.getDate();
        if (days < 0) {
            months--;
            days += new Date(today.getFullYear(), today.getMonth(), 0).getDate();
        }
        if (months < 0) {
            years--;
            months += 12;
        }
        const parts: string[] = [];
        if (years > 0) parts.push(`${years} Year${years > 1 ? 's' : ''}`);
        if (months > 0) parts.push(`${months} Month${months > 1 ? 's' : ''}`);
        if (days > 0 || (years === 0 && months === 0)) parts.push(`${days} Day${days !== 1 ? 's' : ''}`);
        return parts.slice(0, 2).join(', ') || 'N/A';
    };

    const age = firstResult.test_order?.patient?.age || calculateAge(firstResult.test_order?.patient?.date_of_birth);

    const grouped = useMemo(() => {
        const map = new Map<string, TestResult[]>();
        results.forEach((res) => {
            const dept =
                res.test_order?.test?.department ||
                res.test_order?.test?.category?.name ||
                'General';
            if (!map.has(dept)) map.set(dept, []);
            map.get(dept)!.push(res);
        });
        return Array.from(map.entries());
    }, [results]);

    const verifiedDateLabel = (() => {
        const dates = results.map((r) => r.verified_at).filter(Boolean).map((d) => new Date(d as string).getTime());
        return dates.length > 0 ? formatDate(new Date(Math.max(...dates))) : null;
    })();

    const logPrintAction = async () => {
        try {
            await axios.post(route('test-results.log-print'), {
                order_number,
                result_id: firstResult.id,
            });
        } catch (_) {
            // ignore
        }
    };

    const handlePrint = async () => {
        if (isRestricted) return;
        await logPrintAction();
        try {
            if (window.somaDesktop?.printWithoutHeaders) {
                await window.somaDesktop.printWithoutHeaders();
                return;
            }
        } catch (_) {
            // fall through
        }
        window.print();
    };

    const handleDownload = () => {
        if (!canDownload) return;
        // Download the standard-format PDF (not the classic rich report).
        window.location.href = route('test-results.pdf', order_number) + '?format=standard';
    };

    const handleWhatsAppShare = async () => {
        if (!canDownload) return;
        if (isDesktopApp) {
            window.alert('WhatsApp share needs the cloud app URL. On desktop, use Download PDF and attach the file in WhatsApp.');
            return;
        }

        const labName = lab?.name || auth.user?.lab?.name || 'Laboratory';
        let fileUrl = '';
        let fileName = `Standard_Lab_Report_${order_number.replace(/\//g, '-')}.zip`;

        try {
            const zipResponse = await axios.get(
                route('test-results.zip', order_number) + '?format=standard',
            );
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

    const renderInk = (
        user: { first_name: string; last_name: string; signature_path?: string } | null | undefined,
        heightClass: string,
    ) => {
        if (!user) return null;
        const name = `${user.first_name} ${user.last_name}`;
        if (user.signature_path) {
            return <img src={`/storage/${user.signature_path}`} alt="" className={`${heightClass} max-w-[140px] object-contain`} />;
        }
        return <span className="font-script text-lg text-black">{name}</span>;
    };

    const deptRaw = firstResult.test_order?.test?.department || '';
    const dept = deptRaw.toLowerCase();
    const deptRules = lab?.signatory_rules?.departments || [];
    const deptMatch = deptRules.find((d) => d.name.toLowerCase() === dept);
    const signatoryMode = deptMatch?.mode || lab?.signatory_rules?.default_mode || 'single';
    // Dual pad when lab is dual + verified (analysed uses enteredBy when set).
    const useDual = signatoryMode === 'dual' && !!verifiedBy;
    let shouldHideSignatureBlock = false;
    if (lab?.hidden_signature_departments?.length) {
        const rule = lab.hidden_signature_departments.find((d) => d.name.toLowerCase() === dept);
        if (rule) {
            shouldHideSignatureBlock = rule.hide_when_verified ? true : !verifiedBy;
        }
    }

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight print:hidden">
                    Standard Laboratory Report
                </h2>
            }
        >
            <Head title={`Standard Report - ${order_number}`} />

            <div className="py-10 bg-slate-100 min-h-screen print:py-0 print:bg-white print-content">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8 print:w-full print:max-w-none print:px-0">
                    {/* Screen-only navigation / actions — never print or PDF */}
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
                        <div className="flex flex-wrap items-center gap-3">
                            <Link
                                href={route('test-results.index')}
                                className="inline-flex items-center text-sm text-gray-600 hover:text-gray-900"
                            >
                                <ArrowLeft className="h-4 w-4 mr-1" />
                                Back to Results
                            </Link>
                            <Link
                                href={route('test-results.show', order_number)}
                                className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50"
                            >
                                <LayoutTemplate className="h-4 w-4" />
                                Current Report
                            </Link>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {canPrint && (
                                <SecondaryButton onClick={handlePrint} title="Print Standard Report">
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

                    {(isRestrictedByBalance || isRestrictedByHospital) && (
                        <div className="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg flex items-start gap-3 text-red-800 print:hidden">
                            <AlertTriangle className="h-5 w-5 shrink-0 mt-0.5" />
                            <div>
                                <h3 className="font-bold text-base">
                                    {isRestrictedByBalance ? 'Results Locked (Unpaid Balance)' : 'Results Locked (Hospital Blocked)'}
                                </h3>
                                <p className="text-sm mt-1">
                                    {isRestrictedByBalance
                                        ? `Outstanding balance of ${firstResult.test_order?.lab?.currency || lab?.currency || '₦'}${balanceDue.toLocaleString()}. Print/download disabled.`
                                        : 'Referring hospital is blocked. Print/download disabled.'}
                                </p>
                            </div>
                        </div>
                    )}

                    {openCriticalAlerts.length > 0 && (
                        <div className="mb-4 p-4 bg-red-600 text-white rounded-lg print:hidden">
                            <h3 className="font-bold uppercase text-sm tracking-wide">Critical / Panic Value</h3>
                            <ul className="mt-2 space-y-2 text-sm">
                                {openCriticalAlerts.map((alert) => (
                                    <li key={alert.id} className="flex flex-wrap items-center justify-between gap-2 bg-white/10 rounded px-3 py-2">
                                        <span>
                                            <strong>{alert.analyte || alert.test_name}</strong>: {alert.result_value} (
                                            {alert.flag === 'L' ? 'Critical Low' : 'Critical High'})
                                        </span>
                                        {canAckCritical && (
                                            <button
                                                type="button"
                                                className="rounded bg-white px-2.5 py-1 text-xs font-bold text-red-700"
                                                onClick={() => {
                                                    setAckAlert(alert);
                                                    ackForm.setData({ notified_to: '', ack_note: '' });
                                                }}
                                            >
                                                Acknowledge
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <div className="bg-white shadow-sm sm:rounded-lg overflow-hidden print:shadow-none print:rounded-none border border-slate-300 print:border-0">
                        {/* Letterhead (screen); print uses margin space for pre-printed paper */}
                        <div className="print:hidden border-b border-slate-200 p-4 text-center">
                            {lab?.header_url ? (
                                <img src={lab.header_url} alt="Header" className="w-full max-h-40 object-contain mx-auto" />
                            ) : (
                                <>
                                    <h1 className="text-2xl font-bold tracking-wide text-slate-900 uppercase">{lab?.name || 'Laboratory'}</h1>
                                    {lab?.address && <p className="text-xs text-slate-600 mt-1">{lab.address}</p>}
                                    {(lab?.phone || lab?.email) && (
                                        <p className="text-xs text-slate-600">
                                            {[lab?.phone, lab?.email].filter(Boolean).join(' · ')}
                                        </p>
                                    )}
                                </>
                            )}
                        </div>

                        <div
                            className="hidden print:block"
                            style={{ height: `${lab?.web_margin_top || '1.80'}cm` }}
                        />

                        <div className="px-6 py-5 print:px-[12mm] print:py-2">
                            <div className="flex items-center justify-between gap-3 mb-4 print:mb-3">
                                <div className="inline-flex items-center gap-2">
                                    <FileSpreadsheet className="h-5 w-5 text-slate-700 print:hidden" />
                                    <h1 className="text-lg font-bold uppercase tracking-[0.12em] text-black">
                                        Laboratory Report
                                    </h1>
                                </div>
                                <div className="flex items-center gap-2">
                                    {lab?.show_amended_indicator !== false && results.some((r) => r.is_amended) && (
                                        <span className="text-[10px] font-black uppercase tracking-wider text-amber-900 border border-amber-700 bg-amber-100 px-2 py-0.5">
                                            Amended · Rev {Math.max(...results.map((r) => r.revision || 1))}
                                        </span>
                                    )}
                                    <span className="text-[10px] font-bold uppercase tracking-wider text-slate-600 border border-slate-400 px-2 py-0.5 print:hidden">
                                        Standard Format
                                    </span>
                                </div>
                            </div>

                            {lab?.show_amended_indicator !== false && results.some((r) => r.is_amended) && (
                                <div className="mb-4 border border-amber-700 bg-amber-50 px-2 py-2 text-[11px] text-black">
                                    <strong>AMENDED REPORT</strong>
                                    {results
                                        .filter((r) => r.is_amended && r.amendment_reason)
                                        .map((r) => (
                                            <div key={`amd-${r.id}`}>
                                                {r.test_order?.test?.test_name}: {r.amendment_reason}
                                            </div>
                                        ))}
                                </div>
                            )}

                            {/* Classic demographics block */}
                            <table className="w-full border-collapse border border-black text-[11px] text-black mb-5">
                                <tbody>
                                    <tr>
                                        <td className="border border-black px-2 py-1.5 w-1/2 align-top">
                                            <div>
                                                <strong>Patient Name:</strong> {firstResult.test_order?.patient?.first_name}{' '}
                                                {firstResult.test_order?.patient?.last_name}
                                            </div>
                                            <div>
                                                <strong>Patient ID:</strong>{' '}
                                                <span className="font-mono">{firstResult.test_order?.patient?.patient_id}</span>
                                            </div>
                                            <div>
                                                <strong>Sex / Age:</strong> {firstResult.test_order?.patient?.sex || 'N/A'} / {age}
                                            </div>
                                            <div>
                                                <strong>Phone:</strong> {firstResult.test_order?.patient?.phone || 'N/A'}
                                            </div>
                                            {firstResult.test_order?.patient_type === 'hmo' ? (
                                                <>
                                                    <div>
                                                        <strong>HMO:</strong> {firstResult.test_order?.hmo?.name || 'N/A'}
                                                    </div>
                                                    <div>
                                                        <strong>HMO Type:</strong>{' '}
                                                        <span className="uppercase">{firstResult.test_order?.hmo?.type || 'N/A'}</span>
                                                    </div>
                                                </>
                                            ) : firstResult.test_order?.patient_type === 'referred' ||
                                                firstResult.test_order?.hospital ||
                                                firstResult.test_order?.doctor ? (
                                                <>
                                                    {firstResult.test_order?.hospital && (
                                                        <div>
                                                            <strong>Ref. Hospital:</strong> {firstResult.test_order.hospital.name}
                                                        </div>
                                                    )}
                                                    {firstResult.test_order?.doctor && (
                                                        <div>
                                                            <strong>Ref. Doctor:</strong> {firstResult.test_order.doctor.name}
                                                        </div>
                                                    )}
                                                </>
                                            ) : (
                                                <div>
                                                    <strong>Patient Type:</strong> Walk-in
                                                </div>
                                            )}
                                        </td>
                                        <td className="border border-black px-2 py-1.5 w-1/2 align-top">
                                            <div>
                                                <strong>Order No:</strong> <span className="font-mono">{order_number}</span>
                                            </div>
                                            <div>
                                                <strong>Sample Type:</strong> {firstResult.test_order?.sample_type || 'N/A'}
                                            </div>
                                            <div>
                                                <strong>Date Collected / Ordered:</strong>{' '}
                                                {formatDate(firstResult.test_order.ordered_at)}
                                            </div>
                                            <div>
                                                <strong>Report Date:</strong>{' '}
                                                {firstResult.printed_at
                                                    ? formatDate(firstResult.printed_at)
                                                    : formatDate(new Date())}
                                            </div>
                                            <div>
                                                <strong>Status:</strong>{' '}
                                                {results.every((r) => r.verified_at) ? 'VERIFIED' : 'PRELIMINARY'}
                                            </div>
                                            {verifiedDateLabel && (
                                                <div>
                                                    <strong>Date Verified:</strong> {verifiedDateLabel}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            {/* Results by department */}
                            {grouped.map(([department, deptResults]) => (
                                <div key={department} className="mb-5" style={{ pageBreakInside: 'avoid' }}>
                                    <div className="bg-black text-white text-[11px] font-bold uppercase tracking-wider px-2 py-1 print:bg-black">
                                        {department}
                                    </div>
                                    <table className="w-full border-collapse border border-black text-[11px] text-black">
                                        <thead>
                                            <tr className="bg-slate-100 print:bg-slate-100">
                                                <th className="border border-black px-2 py-1.5 text-left font-bold uppercase w-[32%]">
                                                    Investigation
                                                </th>
                                                <th className="border border-black px-2 py-1.5 text-left font-bold uppercase w-[28%]">
                                                    Result
                                                </th>
                                                <th className="border border-black px-2 py-1.5 text-center font-bold uppercase w-[8%]">
                                                    Flag
                                                </th>
                                                <th className="border border-black px-2 py-1.5 text-left font-bold uppercase w-[20%]">
                                                    Reference Interval
                                                </th>
                                                <th className="border border-black px-2 py-1.5 text-left font-bold uppercase w-[12%]">
                                                    Unit
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {deptResults.map((res) => {
                                                const flag = res.is_critical
                                                    ? 'C'
                                                    : abnormalFlag(res.result_value, res.is_abnormal);
                                                const subs = orderedSubEntries(res);
                                                const hasMainValue = !!(res.result_value && String(res.result_value).trim());
                                                return (
                                                    <React.Fragment key={res.id}>
                                                        <tr>
                                                            <td
                                                                className={`border border-black px-2 py-1.5 align-top uppercase ${res.test_order?.test?.parent_id ? 'italic' : 'font-semibold'
                                                                    }`}
                                                            >
                                                                {res.test_order?.test?.test_name}
                                                                {res.test_order?.test?.test_code ? (
                                                                    <span className="block normal-case text-[9px] text-slate-600 font-normal">
                                                                        {res.test_order.test.test_code}
                                                                    </span>
                                                                ) : null}
                                                            </td>
                                                            <td
                                                                className={`border border-black px-2 py-1.5 align-top whitespace-pre-wrap ${res.is_critical || res.is_abnormal ? 'text-red-700 font-bold' : 'font-semibold'
                                                                    }`}
                                                            >
                                                                {hasMainValue ? cleanResultValue(res.result_value) : ''}
                                                                {res.is_critical ? ' *CRITICAL*' : ''}
                                                            </td>
                                                            <td
                                                                className={`border border-black px-2 py-1.5 text-center align-top font-bold ${flag ? 'text-red-700' : ''
                                                                    }`}
                                                            >
                                                                {flag}
                                                            </td>
                                                            <td className="border border-black px-2 py-1.5 align-top">
                                                                {hasMainValue ? res.reference_range || '' : ''}
                                                            </td>
                                                            <td className="border border-black px-2 py-1.5 align-top">
                                                                {hasMainValue ? res.units || '' : ''}
                                                            </td>
                                                        </tr>

                                                        {subs.map(({ key, sub }) => (
                                                            <React.Fragment key={`${res.id}-sub-${key}`}>
                                                                <tr>
                                                                    <td className="border border-black px-2 py-1 pl-4 italic align-top">
                                                                        {sub.name || sub.investigation || ''}
                                                                    </td>
                                                                    <td
                                                                        className={`border border-black px-2 py-1 align-top whitespace-pre-wrap ${sub.is_abnormal ? 'text-red-700 font-bold' : ''
                                                                            }`}
                                                                    >
                                                                        {sub.value}
                                                                    </td>
                                                                    <td
                                                                        className={`border border-black px-2 py-1 text-center align-top font-bold ${sub.is_abnormal ? 'text-red-700' : ''
                                                                            }`}
                                                                    >
                                                                        {abnormalFlag(String(sub.value || ''), !!sub.is_abnormal)}
                                                                    </td>
                                                                    <td className="border border-black px-2 py-1 align-top">
                                                                        {sub.reference_range || sub.reference_value || ''}
                                                                    </td>
                                                                    <td className="border border-black px-2 py-1 align-top">
                                                                        {sub.units || ''}
                                                                    </td>
                                                                </tr>
                                                                {sub.child_results?.map((child: any, i: number) => (
                                                                    <tr key={`${res.id}-sub-${key}-child-${i}`}>
                                                                        <td className="border border-black px-2 py-1 pl-6 text-slate-700 align-top" />
                                                                        <td
                                                                            className={`border border-black px-2 py-1 align-top ${child.is_abnormal ? 'text-red-700 font-bold' : ''
                                                                                }`}
                                                                        >
                                                                            {child.value}
                                                                        </td>
                                                                        <td
                                                                            className={`border border-black px-2 py-1 text-center align-top font-bold ${child.is_abnormal ? 'text-red-700' : ''
                                                                                }`}
                                                                        >
                                                                            {abnormalFlag(String(child.value || ''), !!child.is_abnormal)}
                                                                        </td>
                                                                        <td className="border border-black px-2 py-1 align-top">
                                                                            {child.reference_range || child.reference_value || ''}
                                                                        </td>
                                                                        <td className="border border-black px-2 py-1 align-top">
                                                                            {child.units || ''}
                                                                        </td>
                                                                    </tr>
                                                                ))}
                                                            </React.Fragment>
                                                        ))}

                                                        {Array.isArray(res.culture_isolates) &&
                                                            res.culture_isolates.length > 0 && (
                                                                <tr>
                                                                    <td className="border border-black px-2 py-1.5 font-semibold italic uppercase align-top">
                                                                        Culture Isolate
                                                                    </td>
                                                                    <td className="border border-black px-2 py-1.5 align-top" colSpan={4}>
                                                                        {(() => {
                                                                            const isolates: { label: string; val: string }[] = [];
                                                                            const seen = new Set<string>();
                                                                            res.culture_isolates!.forEach((s: any) => {
                                                                                const label = s.name || s.isolate_name || '';
                                                                                const val = s.parasite_name || '';
                                                                                const k = `${label}[${val}]`;
                                                                                if (label && !seen.has(k)) {
                                                                                    seen.add(k);
                                                                                    isolates.push({ label, val });
                                                                                }
                                                                            });
                                                                            return isolates.map((s, i) => (
                                                                                <div key={i}>
                                                                                    {s.label}
                                                                                    {s.val ? ` (${s.val})` : ''}
                                                                                </div>
                                                                            ));
                                                                        })()}
                                                                    </td>
                                                                </tr>
                                                            )}

                                                        {Array.isArray(res.sensitivities) && res.sensitivities.length > 0 && (
                                                            <tr>
                                                                <td className="border border-black px-2 py-1.5 font-semibold uppercase align-top">
                                                                    Sensitivity
                                                                </td>
                                                                <td className="border border-black px-2 py-1.5 align-top" colSpan={4}>
                                                                    {(() => {
                                                                        const items: { label: string; val: string }[] = [];
                                                                        const seen = new Set<string>();
                                                                        res.sensitivities!.forEach((s: any) => {
                                                                            const label = s.name || s.sensitivity_name || '';
                                                                            const val =
                                                                                s.type === 'number'
                                                                                    ? parseInt(s.value) === 0
                                                                                        ? 'R'
                                                                                        : '+'.repeat(Math.max(0, parseInt(s.value) || 0))
                                                                                    : s.value || '';
                                                                            const k = `${label}[${val}]`;
                                                                            if (label && !seen.has(k)) {
                                                                                seen.add(k);
                                                                                items.push({ label, val });
                                                                            }
                                                                        });
                                                                        return items
                                                                            .map((s) => `${s.label}[${s.val}]`)
                                                                            .join(', ');
                                                                    })()}
                                                                </td>
                                                            </tr>
                                                        )}
                                                    </React.Fragment>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            ))}

                            {/* Comments */}
                            {results.some((r) => r.notes) && (
                                <div className="mb-5 border border-black">
                                    <div className="bg-slate-100 border-b border-black px-2 py-1 text-[11px] font-bold uppercase">
                                        Comments / Interpretation
                                    </div>
                                    <div className="px-2 py-2 space-y-2">
                                        {results.map((res) =>
                                            res.notes ? (
                                                <SafeHtml
                                                    key={`note-${res.id}`}
                                                    className="text-[11px] text-black prose max-w-none prose-sm [&_*]:!text-black"
                                                    html={res.notes}
                                                />
                                            ) : null,
                                        )}
                                    </div>
                                </div>
                            )}

                            {/* Signature / QR */}
                            <div className="mt-8 flex items-end justify-between gap-6" style={{ pageBreakInside: 'avoid' }}>
                                <div className="flex flex-col items-start">
                                    <img
                                        src={qrDataUrl || qrRemoteUrl}
                                        alt="QR Code"
                                        className="w-14 h-14 mb-1"
                                        crossOrigin="anonymous"
                                    />
                                    <div className="text-[10px] uppercase font-bold text-black">Scan to Verify</div>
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
                                                    src={lab?.signature_pad_url || '/signature-pad.svg'}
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
                                                    <p className="absolute left-6 right-1 top-[68%] z-10 flex h-[18%] items-center justify-center text-center text-[8px] font-semibold leading-none text-black translate-x-2">
                                                        {verifiedDateLabel}
                                                    </p>
                                                )}
                                            </div>
                                        ) : verifiedBy ? (
                                            /* Single: further right, clears footer; no underline */
                                            <>
                                                <div className="flex w-[180px] justify-center px-1 pb-1">{renderInk(verifiedBy, 'h-14')}</div>
                                                <p className="text-[10px] uppercase font-bold text-black pt-1 px-1 inline-block">
                                                    Med. Lab. Scientist.
                                                </p>
                                                {verifiedDateLabel && (
                                                    <p className="mt-1 text-[10px] font-semibold text-black">Date Verified: {verifiedDateLabel}</p>
                                                )}
                                            </>
                                        ) : (
                                            <>
                                                <p className="text-xs uppercase font-bold text-black pt-1 px-2 inline-block">
                                                    Med. Lab. Scientist.
                                                </p>
                                                {verifiedDateLabel && (
                                                    <p className="mt-1 text-[10px] font-semibold text-black">Date Verified: {verifiedDateLabel}</p>
                                                )}
                                            </>
                                        )}
                                    </div>
                                )}
                            </div>

                            <p className="mt-6 text-center text-[10px] font-semibold uppercase tracking-widest text-slate-600">
                                — End of Report — {order_number} —
                            </p>
                        </div>

                        <div
                            className="hidden print:block"
                            style={{ height: `${lab?.web_margin_bottom || '4.5'}cm` }}
                        />

                        <div className="print:hidden border-t border-slate-200 p-4 text-center text-xs text-slate-600">
                            {lab?.footer_url ? (
                                <img src={lab.footer_url} alt="Footer" className="w-full max-h-40 object-contain mx-auto" />
                            ) : (
                                <p>
                                    {lab?.name || 'Laboratory'}
                                    {lab?.address ? ` · ${lab.address}` : ''}
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            </div>

            <Modal show={!!ackAlert} onClose={() => setAckAlert(null)}>
                <div className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 mb-2 flex items-center">
                        <AlertTriangle className="mr-2 h-5 w-5 text-red-600" />
                        Acknowledge Critical Value
                    </h2>
                    {ackAlert && (
                        <p className="text-sm text-gray-600 mb-4">
                            <strong>{ackAlert.analyte || ackAlert.test_name}</strong>: {ackAlert.result_value}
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
                            <InputLabel htmlFor="std_notified_to" value="Clinician / Person Notified" />
                            <input
                                id="std_notified_to"
                                className="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
                                value={ackForm.data.notified_to}
                                onChange={(e) => ackForm.setData('notified_to', e.target.value)}
                                required
                            />
                            <InputError message={ackForm.errors.notified_to} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="std_ack_note" value="Note (optional)" />
                            <textarea
                                id="std_ack_note"
                                className="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
                                rows={3}
                                value={ackForm.data.ack_note}
                                onChange={(e) => ackForm.setData('ack_note', e.target.value)}
                            />
                        </div>
                        <div className="flex justify-end gap-3">
                            <SecondaryButton type="button" onClick={() => setAckAlert(null)}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={ackForm.processing} className="bg-red-600 hover:bg-red-700">
                                Confirm Acknowledgement
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>

            <style>{`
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
                    html, html.dark, body, html.dark body, #app, #app > div, main {
                        background: #ffffff !important;
                        background-color: #ffffff !important;
                        background-image: none !important;
                        color-scheme: light !important;
                    }
                    html, body {
                        margin: 0 !important;
                        padding: 0 !important;
                        width: 100% !important;
                        min-width: 100% !important;
                        overflow: visible !important;
                        background: #ffffff !important;
                    }
                    ::-webkit-scrollbar {
                        display: none !important;
                        width: 0 !important;
                        height: 0 !important;
                    }
                    .print-content { background: #ffffff !important; background-color: #ffffff !important; }
                }
            `}</style>
        </AuthenticatedLayout>
    );
}
