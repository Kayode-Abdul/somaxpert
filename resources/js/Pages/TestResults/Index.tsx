import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import axios from 'axios';
import {
    Search,
    FileText,
    CheckCircle,
    AlertTriangle,
    Clock,
    Shield,
    Download,
    Eye,
    Activity,
    User,
    Share2,
    Mail,
    Phone,
    Lock
} from 'lucide-react';
import { useState } from 'react';
import { formatDate } from '@/Utils/dateUtils';
import TextInput from '@/Components/TextInput';
import PrimaryButton from '@/Components/PrimaryButton';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import PaginationComp from '@/Components/Pagination';

interface Patient {
    id: number;
    first_name: string;
    last_name: string;
    patient_id: string;
    patient_type?: string;
}

interface Test {
    id: number;
    test_name: string;
    test_code: string;
}

interface TestOrder {
    id: number;
    order_number: string;
    patient: Patient;
    test: Test;
    price?: string;
    discount?: string;
    amount_paid?: string;
}

interface TestResult {
    id: number;
    test_order_id: number;
    result_value: string | null;
    result_type: string | null;
    reference_range: string | null;
    units: string | null;
    is_abnormal: boolean;
    verified_by: number | null;
    verified_at: string | null;
    created_at: string;
    notes?: string | null;
    test_order: TestOrder;
    verified_by_user?: {
        first_name: string;
        last_name: string;
    };
}

interface GroupedResult {
    order_number: string;
    patient_id: number;
    patient: Patient;
    results: TestResult[];
    verified_at: string | null;
    is_abnormal: boolean;
    is_critical?: boolean;
    is_amended?: boolean;
    max_revision?: number;
    created_at: string;
    hospitalBlocked?: boolean;
    batchBalance?: number;
    orderPatientType?: string;
}

interface PaginatedResults {
    data: GroupedResult[];
    links: any[];
    total: number;
}

export default function Index({ auth, results, filters, openCriticalCount = 0 }: PageProps<{
    results: PaginatedResults;
    filters: { search?: string; patient_type?: string };
    openCriticalCount?: number;
}>) {
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [sharingResult, setSharingResult] = useState<GroupedResult | null>(null);
    const { is_native } = usePage<PageProps>().props;
    const isDesktopApp = Boolean(is_native) || Boolean(typeof window !== 'undefined' && window.somaDesktop);
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
    });

    const checkIsRestricted = (group: GroupedResult) => {
        if (group.hospitalBlocked) return true;
        
        const isWalkIn = group.orderPatientType === 'walk-in';
        if (!isWalkIn) return false;

        const balanceDue = group.batchBalance || 0;
        return balanceDue > 0.01;
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('test-results.index'), { ...filters, search: searchTerm }, { preserveState: true });
    };

    const handlePatientTypeFilter = (patientType: string) => {
        const newFilters: typeof filters = { ...filters, patient_type: patientType };
        if (patientType === 'all') delete newFilters.patient_type;
        router.get(route('test-results.index'), newFilters, { preserveState: true });
    };

    const handleDownloadPdf = (orderNumber: string) => {
        window.open(route('test-results.pdf', orderNumber));
    };

    const handleWhatsAppShare = async (group: GroupedResult) => {
        if (isDesktopApp) {
            window.alert('WhatsApp share needs the cloud app URL. On desktop, use Download PDF and attach the file in WhatsApp.');
            return;
        }

        const labName = auth.user?.lab?.name || 'Laboratory';

        let fileUrl = '';
        let fileName = `Lab_Report_${group.order_number.replace(/\//g, '-')}.zip`;

        try {
            const zipResponse = await axios.get(route('test-results.zip', group.order_number));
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

    const handleEmailShare = (e: React.FormEvent) => {
        e.preventDefault();
        if (!sharingResult) return;

        post(route('test-results.email', sharingResult.order_number), {
            onSuccess: () => {
                setSharingResult(null);
                reset();
            }
        });
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Laboratory Results</h2>}
        >
            <Head title="Test Results" />

            <div className="py-12 bg-white min-h-screen">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    <div className="flex flex-col gap-6 bg-white dark:bg-gray-800 p-6 rounded-lg shadow-sm border dark:border-gray-700">
                        <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                            <div className="flex items-center space-x-4 flex-1 w-full max-w-md">
                                <form onSubmit={handleSearch} className="relative w-full">
                                    <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
                                    <TextInput
                                        className="pl-10 w-full"
                                        placeholder="Search by patient or ID..."
                                        value={searchTerm}
                                        onChange={(e) => setSearchTerm(e.target.value)}
                                    />
                                </form>
                            </div>
                            <div className="flex flex-wrap items-center gap-3 text-sm text-gray-500">
                                {openCriticalCount > 0 && (
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-red-600 px-3 py-1 text-xs font-bold uppercase tracking-wide text-white">
                                        <AlertTriangle className="h-3.5 w-3.5" />
                                        {openCriticalCount} Open Critical
                                    </span>
                                )}
                                <span className="inline-flex items-center">
                                    <Activity className="h-4 w-4 mr-2 text-indigo-500" />
                                    <strong>{results.total}</strong>&nbsp;Total Results
                                </span>
                            </div>
                        </div>

                        {/* Patient Type Filters as Buttons */}
                        <div className="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-none border-t border-gray-100 dark:border-gray-800 pt-4 -mx-6 px-6">
                            {[
                                { value: 'all', label: 'All Patients' },
                                { value: 'walk-in', label: 'Walk-in' },
                                { value: 'referred', label: 'Doctor Referred' },
                                { value: 'hmo', label: 'HMO' }
                            ].map((type) => {
                                const isActive = (filters.patient_type || 'all') === type.value;
                                return (
                                    <button
                                        key={type.value}
                                        type="button"
                                        onClick={() => handlePatientTypeFilter(type.value)}
                                        className={`px-4 py-2 text-xs font-bold whitespace-nowrap border-b-2 transition-all duration-200 ${
                                            isActive
                                                ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400 font-black'
                                                : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300 hover:border-gray-300 dark:hover:border-gray-600'
                                        }`}
                                    >
                                        {type.label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        {results.data.map((group) => (
                            <div key={group.order_number} className="bg-white dark:bg-gray-800 rounded-xl shadow-sm border dark:border-gray-700 overflow-hidden hover:shadow-md transition-shadow">
                                <div className="p-5 border-b dark:border-gray-700 bg-white flex justify-between items-start">
                                    <div>
                                        <div className="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1">Order Ref</div>
                                        <span className="font-mono text-sm font-bold text-indigo-600 dark:text-indigo-400">
                                            {group.order_number}
                                        </span>
                                    </div>
                                    <div className="flex flex-col items-end gap-1">
                                        {group.verified_at ? (
                                            <span className="flex items-center text-[10px] font-bold text-green-600 bg-green-50 dark:bg-green-900/20 px-2 py-1 rounded">
                                                <Shield className="h-3 w-3 mr-1" /> VERIFIED
                                            </span>
                                        ) : (
                                            <span className="flex items-center text-[10px] font-bold text-yellow-600 bg-yellow-50 dark:bg-yellow-900/20 px-2 py-1 rounded">
                                                <Clock className="h-3 w-3 mr-1" /> PRELIMINARY
                                            </span>
                                        )}
                                        {group.is_critical && (
                                            <span className="flex items-center text-[10px] font-black text-white bg-red-600 px-2 py-1 rounded shadow-sm uppercase tracking-wide">
                                                <AlertTriangle className="h-3 w-3 mr-1" /> Critical
                                            </span>
                                        )}
                                        {auth.user?.lab?.show_amended_indicator !== false && group.is_amended && (
                                            <span className="flex items-center text-[10px] font-black text-amber-900 bg-amber-100 px-2 py-1 rounded shadow-sm uppercase tracking-wide">
                                                Amended · Rev {group.max_revision || 1}
                                            </span>
                                        )}
                                        {group.is_abnormal && !group.is_critical && (
                                            <span className="flex items-center text-[10px] font-bold text-red-600 bg-red-50 dark:bg-red-900/20 px-2 py-1 rounded shadow-sm">
                                                <AlertTriangle className="h-3 w-3" />
                                            </span>
                                        )}
                                    </div>
                                </div>
                                <div className="p-5 space-y-4">
                                    <div className="flex items-center gap-3">
                                        <div className="h-10 w-10 rounded-full bg-gray-100 dark:bg-gray-700 flex items-center justify-center">
                                            <User className="h-5 w-5 text-gray-500" />
                                        </div>
                                        <div>
                                            <div className="font-bold text-gray-900 dark:text-gray-100 capitalize">
                                                {group.patient?.first_name || 'Unknown'} {group.patient?.last_name || 'Patient'}
                                            </div>
                                            <div className="text-xs text-gray-500 font-mono">
                                                {group.patient?.patient_id || ''}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="bg-white p-4 rounded-lg space-y-3">
                                        {group.results.map((res) => (
                                            <div key={res.id} className="flex justify-between items-center border-b dark:border-gray-700 last:border-0 pb-2 last:pb-0">
                                                <div className="flex-1">
                                                    <div className="text-[10px] font-bold text-gray-500 uppercase">Test Parameter</div>
                                                    <div className="text-sm font-bold text-gray-800 dark:text-gray-200 truncate pr-2">
                                                        {res.test_order?.test?.test_name || 'Deleted Test'}
                                                    </div>
                                                </div>
                                                <div className="text-right">
                                                    <div className="text-[10px] font-bold text-gray-500 uppercase">Result</div>
                                                    <div className={`text-sm font-black ${res.is_abnormal
                                                        ? res.result_value?.includes('(High)') ? 'text-red-600'
                                                            : res.result_value?.includes('(Low)') ? 'text-blue-600'
                                                                : 'text-orange-600'
                                                        : 'text-green-600'
                                                        }`}>
                                                        <span className="whitespace-pre-wrap">{res.result_value?.replace(/ \((High|Low)\)/, '') || ''}</span>
                                                        {res.is_abnormal && res.result_value && (
                                                            <span className={`ml-1 text-[9px] px-1 rounded ${res.result_value.includes('(High)')
                                                                ? 'bg-red-100 text-red-800'
                                                                : res.result_value.includes('(Low)')
                                                                    ? 'bg-blue-100 text-blue-800'
                                                                    : 'bg-orange-100 text-orange-800'
                                                                }`}>
                                                                {res.result_value.includes('(High)') ? 'H' : res.result_value.includes('(Low)') ? 'L' : '!'}
                                                            </span>
                                                        )}
                                                        <span className="text-[10px] font-normal text-gray-500 ml-1">{res.units}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    <div className="flex justify-between items-center pt-4 border-t dark:border-gray-700">
                                        <div className="flex items-center text-xs text-gray-500">
                                            <FileText className="h-3.5 w-3.5 mr-1" />
                                            {formatDate(group.created_at)}
                                        </div>
                                        <div className="flex gap-1">

                                            <Link
                                                href={route('test-results.show', group.order_number)}
                                                className="p-1.5 rounded hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-indigo-600 transition-colors"
                                                title="View & Print Report"
                                            >
                                                <Eye className="h-4 w-4" />
                                            </Link>
                                            {checkIsRestricted(group) ? (
                                                <span 
                                                    className="p-1.5 text-red-500 flex items-center" 
                                                    title={group.hospitalBlocked ? "Locked - Hospital is blocked" : "Locked - Walk-in patient has unpaid balance"}
                                                >
                                                    <Lock className="h-4 w-4 animate-pulse" />
                                                </span>
                                            ) : (
                                                <>
                                                    {!isDesktopApp && (
                                                        <button
                                                            onClick={() => handleWhatsAppShare(group)}
                                                            className="p-1.5 rounded hover:bg-green-50 dark:hover:bg-green-900/20 text-gray-400 hover:text-green-600 transition-colors"
                                                            title="Share via WhatsApp"
                                                        >
                                                            <Phone className="h-4 w-4" />
                                                        </button>
                                                    )}
                                                    <button
                                                        onClick={() => setSharingResult(group)}
                                                        className="p-1.5 rounded hover:bg-blue-50 dark:hover:bg-blue-900/20 text-gray-400 hover:text-blue-600 transition-colors"
                                                        title="Share via Email"
                                                    >
                                                        <Mail className="h-4 w-4" />
                                                    </button>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        ))}

                        {results.data.length === 0 && (
                            <div className="col-span-full py-12 text-center bg-white dark:bg-gray-800 rounded-lg border dark:border-gray-700">
                                <Activity className="h-12 w-12 text-gray-300 mx-auto mb-4" />
                                <p className="text-gray-500 italic">No laboratory results released yet.</p>
                            </div>
                        )}
                    </div>

                    <PaginationComp links={results.links} />
                </div>
            </div>

            {/* Email Share Modal */}
            <Modal show={sharingResult !== null} onClose={() => setSharingResult(null)}>
                <div className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4 flex items-center">
                        <Share2 className="mr-2 h-5 w-5 text-indigo-500" />
                        Share Report via Email
                    </h2>

                    <form onSubmit={handleEmailShare} className="space-y-4">
                        <div>
                            <InputLabel htmlFor="email" value="Recipient Email Address" />
                            <TextInput
                                id="email"
                                type="email"
                                className="mt-1 block w-full"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="patient@example.com"
                                required
                            />
                            <InputError message={errors.email} className="mt-2" />
                        </div>

                        <div className="mt-6 flex justify-end gap-3">
                            <SecondaryButton onClick={() => setSharingResult(null)}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={processing}>
                                <Mail className="mr-2 h-4 w-4" />
                                Send Report
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
