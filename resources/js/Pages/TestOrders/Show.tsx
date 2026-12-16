import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { PageProps } from '@/types';
import {
    ArrowLeft,
    User,
    FlaskConical,
    Clock,
    FileText,
    CheckCircle,
    TestTube,
    Loader,
    Package,
    CreditCard,
    Percent,
    Edit3,
    AlertTriangle,
    X,
    Shield,
    Tag,
    Info,
    Building2,
    UserCircle,
    Pencil,
    Edit,
    Plus,
    Trash2,
    DollarSign,
    Save,
    Activity,
    CheckCircle2,
    Upload,
    Printer,
    Eye
} from 'lucide-react';
import { Editor } from '@tinymce/tinymce-react';
import React, { useState, FormEvent, ChangeEvent, useEffect } from 'react';
import SafeHtml from '@/Components/SafeHtml';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Modal from '@/Components/Modal';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';

interface Patient {
    id: number;
    first_name: string;
    last_name: string;
    patient_id: string;
    email: string;
    phone: string;
    sex: string;
    date_of_birth: string;
    age_group?: string;
    patient_type?: string;
    hmo_type?: string;
    hmo?: { id: number; name: string } | null;
    wallet_balance?: string | number;
}

interface Test {
    id: number;
    test_name: string;
    test_code: string;
    turnaround_time: string;
    has_subtests: boolean;
    has_sensitivity?: boolean;
    has_culture_isolate?: boolean;
    units?: string;
    reference_range?: string;
    reference_range_male?: string;
    reference_range_female?: string;
    reference_range_adult?: string;
    reference_range_child?: string;
    subtest_definitions?: any[];
}

interface User {
    id: number;
    first_name: string;
    last_name: string;
}

interface Hospital {
    id: number;
    name: string;
}

interface Doctor {
    id: number;
    name: string;
}

interface TestResultRevision {
    id: number;
    revision: number;
    reason: string;
    amended_at?: string | null;
    amended_by?: { first_name: string; last_name: string } | null;
    result_value?: string | null;
}

interface TestResult {
    id: number;
    result_value: string;
    units: string | null;
    reference_range: string | null;
    is_abnormal: boolean;
    is_critical?: boolean;
    verified_at: string | null;
    printed_at?: string | null;
    revision?: number;
    is_amended?: boolean;
    amendment_reason?: string | null;
    amended_at?: string | null;
    subtest_results?: any;
    sensitivities?: any[];
    culture_isolates?: any[];
    notes?: string | null;
    interpretation?: string | null;
    revisions?: TestResultRevision[];
}

interface TestOrder {
    id: number;
    order_number: string;
    test_id: number;
    price: string;
    discount: string;
    amount_paid: string;
    payment_status: 'pending' | 'partial' | 'paid';
    status: 'pending' | 'collected' | 'processing' | 'completed' | 'cancelled';
    test: Test;
    result?: TestResult;
    selected_subtests?: string[] | null;
    patient_type?: string;
    hospital?: Hospital | null;
}

interface Summary {
    totalPrice: number;
    totalDiscount: number;
    totalPaid: number;
    balance: number;
    paymentStatus: 'paid' | 'partial' | 'pending';
}

export default function Show({ auth, orderNumber, patient, orderedBy, hospital, doctor, orderedAt, notes, orders, summary, sensitivities, cultureIsolates, suggestions, hospitalBlocked }: PageProps<{
    orderNumber: string;
    patient: Patient;
    orderedBy: User;
    hospital: Hospital | null;
    doctor: Doctor | null;
    orderedAt: string;
    notes: string | null;
    orders: TestOrder[];
    summary: Summary;
    sensitivities: any[];
    cultureIsolates: any[];
    suggestions?: any;
    hospitalBlocked?: boolean;
}>) {
    const currency = auth?.user?.lab?.currency || '₦';

    const [sensitivityInput, setSensitivityInput] = useState('');
    const [resultModalOrder, setResultModalOrder] = useState<TestOrder | null>(null);
    const [adjustUnitVisible, setAdjustUnitVisible] = useState<Record<string, boolean>>({});
    const [adjustRangeVisible, setAdjustRangeVisible] = useState<Record<string, boolean>>({});
    const { data, setData, post, processing, errors, reset } = useForm({
        test_order_id: 0,
        result_value: '',
        units: '',
        reference_range: '',
        is_abnormal: false,
        notes: '',
        interpretation: '', // Only 'high' or 'low'
        subtest_results: {} as Record<string, any>,
        sensitivities: [] as any[],
        culture_isolates: [] as any[],
        amend_reason: '',
    });

    const isResultLocked = (result?: TestResult | null) =>
        !!(result && (result.verified_at || result.printed_at));

    const [isOnline, setIsOnline] = useState(typeof navigator !== 'undefined' ? navigator.onLine : true);
    useEffect(() => {
        if (typeof window === 'undefined') return;
        const handleOnline = () => setIsOnline(true);
        const handleOffline = () => setIsOnline(false);
        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);
        return () => {
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    const [showPaymentModal, setShowPaymentModal] = useState(false);
    const paymentForm = useForm({
        order_number: orderNumber,
        amount_paid: summary.balance,
        payment_method: 'Cash',
        payment_date: new Date().toISOString().split('T')[0],
        notes: '',
    });

    const openResultModal = (order: TestOrder) => {
        setResultModalOrder(order);
        let currentInterpretation = '';
        let cleanValue = order.result?.result_value || '';

        if (order.result?.is_abnormal) {
            if (cleanValue.includes('(High)')) {
                currentInterpretation = 'high';
                cleanValue = cleanValue.replace(' (High)', '');
            } else if (cleanValue.includes('(Low)')) {
                currentInterpretation = 'low';
                cleanValue = cleanValue.replace(' (Low)', '');
            }
        }

        const subtestResults: any = {};
        const hasSubtests = !!order.test.has_subtests;
        const subtestDefinitions = order.test.subtest_definitions || [];
        const existingSubResults = order.result?.subtest_results || {};

        // Determine if patient is a child (used for age-based range selection)
        const isChild = (() => {
            const ageGroup = patient?.age_group?.toLowerCase();
            if (ageGroup === 'child') return true;
            if (ageGroup === 'adult') return false;
            if (patient?.date_of_birth) {
                const dob = new Date(patient.date_of_birth);
                const today = new Date();
                let age = today.getFullYear() - dob.getFullYear();
                const m = today.getMonth() - dob.getMonth();
                if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) age--;
                return age < 18;
            }
            return false;
        })();

        const subtestSelections = (order.selected_subtests && order.selected_subtests.length > 0)
            ? order.selected_subtests
            : (hasSubtests ? subtestDefinitions.map((d: any) => d.id || d.name || d.investigation) : []);

        const stripInterpretation = (val: string) => {
            return (val || '').replace(/ \((High|Low)\)/g, '');
        };

        // Helper to build entry object
        const buildEntry = (subId: string, isDef: boolean) => {
            const existing = existingSubResults[subId] || {};
            const definition = isDef ? subtestDefinitions.find((d: any) =>
                (d.id && String(d.id) === String(subId)) ||
                (d.name && String(d.name) === String(subId)) ||
                (d.investigation && String(d.investigation) === String(subId))
            ) : null;

            let subRef = existing.reference_range || definition?.reference_range || definition?.reference_value || '';
            const sex = patient?.sex?.toLowerCase();

            // Priority: sex-specific > age-specific > general
            if (sex === 'male' && definition?.reference_range_male) {
                subRef = definition.reference_range_male;
            } else if (sex === 'female' && definition?.reference_range_female) {
                subRef = definition.reference_range_female;
            } else if (isChild && definition?.reference_range_child) {
                subRef = definition.reference_range_child;
            } else if (!isChild && definition?.reference_range_adult) {
                subRef = definition.reference_range_adult;
            }

            return {
                name: existing.name || definition?.name || definition?.investigation || subId,
                value: stripInterpretation(existing.value) || '',
                units: existing.units || definition?.units || '',
                reference_range: subRef,
                additional_ranges: definition?.additional_ranges || [],
                is_abnormal: existing.is_abnormal || false,
                interpretation: existing.interpretation || '',
                child_results: existing.child_results ? existing.child_results.map((child: any) => ({
                    ...child,
                    value: stripInterpretation(child.value)
                })) : undefined,
            };
        };

        const finalSubResults: any = {};

        // 1. Order tests using the array sequence of definitions to prevent integer key sorting 
        if (subtestSelections && subtestSelections.length > 0) {
            subtestSelections.forEach((defKey: string) => {
                const key = String(defKey);
                finalSubResults[key] = buildEntry(key, !existingSubResults[key]);
            });
        }

        // 2. Append any custom/orphan entries not in definitions
        Object.keys(existingSubResults).forEach(key => {
            if (!finalSubResults[key]) {
                finalSubResults[key] = buildEntry(key, false);
            }
        });

        let mainRef = order.result?.reference_range || order.test.reference_range || '';
        const patientSex = patient?.sex?.toLowerCase();

        // Priority: sex-specific > age-specific > general
        if (patientSex === 'male' && order.test.reference_range_male) {
            mainRef = order.test.reference_range_male;
        } else if (patientSex === 'female' && order.test.reference_range_female) {
            mainRef = order.test.reference_range_female;
        } else if (isChild && order.test.reference_range_child) {
            mainRef = order.test.reference_range_child;
        } else if (!isChild && order.test.reference_range_adult) {
            mainRef = order.test.reference_range_adult;
        }

        setData({
            test_order_id: order.id,
            result_value: cleanValue || '',
            units: order.result?.units || order.test.units || '',
            reference_range: mainRef,
            is_abnormal: order.result?.is_abnormal || false,
            notes: order.result?.notes || '',
            interpretation: currentInterpretation,
            subtest_results: finalSubResults,
            sensitivities: order.result?.sensitivities || [],
            culture_isolates: order.result?.culture_isolates || [],
            amend_reason: '',
        });
    };

    const closeResultModal = () => {
        setResultModalOrder(null);
        reset();
    };

    const addExtraSubtest = () => {
        const id = `extra-${Date.now()}`;
        setData('subtest_results', {
            ...data.subtest_results,
            [id]: {
                name: '',
                value: '',
                units: '',
                reference_range: '',
                is_abnormal: false,
                interpretation: '',
                is_custom: true
            }
        });
    };

    const addSubtestRow = (id: string, name: string) => {
        const newEntry = {
            value: '',
            units: data.subtest_results[id]?.units || '',
            reference_range: data.subtest_results[id]?.reference_range || '',
            is_abnormal: false,
            interpretation: 'normal',
        };

        const updated = { ...data.subtest_results };
        if (!updated[id].child_results) {
            updated[id].child_results = [];
        }
        updated[id].child_results.push(newEntry);

        setData('subtest_results', updated);
    };

    const removeChildResult = (parentId: string, childIndex: number) => {
        const updated = { ...data.subtest_results };
        if (updated[parentId]?.child_results) {
            updated[parentId].child_results.splice(childIndex, 1);
        }
        setData('subtest_results', updated);
    };

    const removeSubtest = (id: string) => {
        const updated = { ...data.subtest_results };
        delete updated[id];
        setData('subtest_results', updated);
    };

    const submitResult = (e: FormEvent) => {
        e.preventDefault();

        let finalValue = data.result_value;
        let isAbnormal = data.is_abnormal;

        if (data.interpretation === 'high') {
            finalValue = `${data.result_value} (High)`;
            isAbnormal = true;
        } else if (data.interpretation === 'low') {
            finalValue = `${data.result_value} (Low)`;
            isAbnormal = true;
        }

        const processedSubtestResults: any = {};
        let subtestIsAbnormal = false;

        if (Object.keys(data.subtest_results).length > 0) {
            Object.entries(data.subtest_results).forEach(([id, res]) => {
                let val = res.value;
                if (res.interpretation === 'high') {
                    val = `${res.value} (High)`;
                    subtestIsAbnormal = true;
                } else if (res.interpretation === 'low') {
                    val = `${res.value} (Low)`;
                    subtestIsAbnormal = true;
                }

                let processedChildResults = [];
                if (res.child_results && Array.isArray(res.child_results)) {
                    processedChildResults = res.child_results.map((child: any) => {
                        let childVal = child.value;
                        if (child.interpretation === 'high') {
                            childVal = `${child.value} (High)`;
                            subtestIsAbnormal = true;
                        } else if (child.interpretation === 'low') {
                            childVal = `${child.value} (Low)`;
                            subtestIsAbnormal = true;
                        }
                        return {
                            ...child,
                            value: childVal,
                            is_abnormal: child.is_abnormal || (child.interpretation !== '' && child.interpretation !== 'normal')
                        };
                    });
                }

                processedSubtestResults[id] = {
                    ...res,
                    value: val,
                    is_abnormal: res.is_abnormal || (res.interpretation !== '' && res.interpretation !== 'normal'),
                    child_results: processedChildResults.length > 0 ? processedChildResults : undefined
                };
            });

            if (subtestIsAbnormal) isAbnormal = true;
        }

        if (Object.keys(data.subtest_results).length > 0 && (!finalValue || finalValue === '')) {
            finalValue = '';
        }

        const locked = isResultLocked(resultModalOrder?.result);
        const requireAmendReason = auth?.user?.lab?.show_amended_indicator !== false;
        if (locked && requireAmendReason && !String(data.amend_reason || '').trim()) {
            return;
        }

        router.post(route('test-results.store'), {
            test_order_id: data.test_order_id,
            result_value: finalValue,
            units: data.units,
            reference_range: data.reference_range,
            is_abnormal: isAbnormal,
            notes: data.notes,
            interpretation: data.interpretation,
            subtest_results: processedSubtestResults,
            sensitivities: data.sensitivities,
            culture_isolates: data.culture_isolates,
            amend_reason: locked ? (data.amend_reason || undefined) : undefined,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                closeResultModal();
            },
        } as any);
    };

    const getStatusColor = (status: string) => {
        switch (status) {
            case 'pending': return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400';
            case 'collected': return 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400';
            case 'processing': return 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-400';
            case 'completed': return 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400';
            case 'cancelled': return 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400';
            default: return 'bg-gray-100 text-gray-800';
        }
    };

    const getPaymentStatusColor = (status: string) => {
        switch (status) {
            case 'paid': return 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400';
            case 'partial': return 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-400';
            case 'pending': return 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400';
            default: return 'bg-gray-100 text-gray-800';
        }
    };

    const updateTestStatus = (orderId: number, status: string) => {
        router.patch(route('test-orders.update-status', orderId), { status }, { preserveScroll: true });
    };

    const updateAllStatus = (status: string) => {
        router.patch(route('test-orders.update-batch-status', orderNumber), { status }, { preserveScroll: true });
    };

    const submitPayment = (e: FormEvent) => {
        e.preventDefault();
        paymentForm.post(route('payments.store-batch'), {
            onSuccess: () => {
                setShowPaymentModal(false);
                paymentForm.reset();
            }
        });
    };

    const overallPaymentStatus = summary.paymentStatus;
    const isHospitalPatient = orders[0]?.patient_type === 'referred' || !!orders[0]?.hospital;
    const canPrintReceipt = !hospitalBlocked && (summary.balance <= 0.01 || isHospitalPatient || summary.totalPaid > 0);
    const hasResults = orders.some(o => !!o.result);

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Order Details</h2>}
        >
            <Head title={`Order ${orderNumber}`} />

            <div className="py-12">
                <div className="max-w-5xl mx-auto sm:px-6 lg:px-8">
                    <div className="mb-6 flex items-center justify-between">
                        <Link
                            href={route('test-orders.index')}
                            className="flex items-center text-sm text-gray-600 dark:text-gray-400 hover:text-indigo-600 transition-colors"
                        >
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Back to Orders
                        </Link>
                        <div className="flex gap-2">
                            {hasResults && (
                                <Link
                                    href={route('test-results.show', orderNumber)}
                                    className="inline-flex items-center px-4 py-2 bg-purple-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-700 active:bg-purple-900 focus:outline-none focus:border-purple-900 focus:ring ring-purple-300 disabled:opacity-25 transition ease-in-out duration-150 shadow-sm"
                                >
                                    <Eye className="h-4 w-4 mr-2" />
                                    View Lab Results
                                </Link>
                            )}
                            {canPrintReceipt && (
                                <>
                                    <a
                                        href={route('test-orders.receipt-view', orderNumber)}
                                        target="_blank"
                                        className="inline-flex items-center px-4 py-2 bg-emerald-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-emerald-700 active:bg-emerald-900 focus:outline-none focus:border-emerald-900 focus:ring ring-emerald-300 disabled:opacity-25 transition ease-in-out duration-150 shadow-sm"
                                    >
                                        <Printer className="h-4 w-4 mr-2" />
                                        Print Receipt
                                    </a>
                                    <a
                                        href={route('test-orders.receipt', orderNumber)}
                                        className="inline-flex items-center px-4 py-2 bg-emerald-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-emerald-700 active:bg-emerald-900 focus:outline-none focus:border-emerald-900 focus:ring ring-emerald-300 disabled:opacity-25 transition ease-in-out duration-150 shadow-sm"
                                    >
                                        <FileText className="h-4 w-4 mr-2" />
                                        Download Receipt
                                    </a>
                                </>
                            )}
                            {!hospitalBlocked && (
                                <a
                                    href={route('test-orders.invoice-view', orderNumber)}
                                    target="_blank"
                                    className="inline-flex items-center px-4 py-2 bg-slate-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-slate-700 active:bg-slate-900 focus:outline-none focus:border-slate-900 focus:ring ring-slate-300 disabled:opacity-25 transition ease-in-out duration-150 shadow-sm"
                                >
                                    <Printer className="h-4 w-4 mr-2" />
                                    Print Invoice
                                </a>
                            )}
                            {!hospitalBlocked && (
                                <a
                                    href={route('test-orders.invoice', orderNumber)}
                                    className="inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 active:bg-blue-900 focus:outline-none focus:border-blue-900 focus:ring ring-blue-300 disabled:opacity-25 transition ease-in-out duration-150 shadow-sm"
                                >
                                    <FileText className="h-4 w-4 mr-2" />
                                    Download PDF
                                </a>
                            )}
                            <Link
                                href={route('test-orders.edit-batch', orderNumber)}
                                className="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 active:bg-indigo-900 focus:outline-none focus:border-indigo-900 focus:ring ring-indigo-300 disabled:opacity-25 transition ease-in-out duration-150 shadow-sm"
                            >
                                <Edit className="h-4 w-4 mr-2" />
                                Edit Order
                            </Link>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6 mb-6 border dark:border-gray-700">
                        <div className="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                            <div>
                                <div className="flex items-center gap-3">
                                    <Package className="h-6 w-6 text-indigo-500" />
                                    <h1 className="text-2xl font-black text-gray-900 dark:text-gray-100 font-mono">
                                        {orderNumber}
                                    </h1>
                                </div>
                                <p className="text-sm text-gray-500 mt-1 flex items-center">
                                    <Clock className="h-4 w-4 mr-1" />
                                    {new Date(orderedAt).toLocaleString()}
                                </p>
                            </div>
                            <div className="flex gap-2">
                                <SecondaryButton onClick={() => updateAllStatus('collected')}>
                                    <TestTube className="h-4 w-4 mr-1" />
                                    Mark All Collected
                                </SecondaryButton>
                                <SecondaryButton onClick={() => updateAllStatus('processing')}>
                                    <Loader className="h-4 w-4 mr-1" />
                                    Mark All Processing
                                </SecondaryButton>
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div className="lg:col-span-2 space-y-6">
                            <div className="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6 border dark:border-gray-700">
                                <h3 className="text-sm font-bold text-gray-500 uppercase tracking-widest border-b pb-2 mb-4 dark:border-gray-700">
                                    Patient Information
                                </h3>
                                <div className="flex items-center">
                                    <div className="h-12 w-12 rounded-full bg-indigo-100 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 font-black text-lg mr-4">
                                        {(patient?.first_name || '?').charAt(0)}{(patient?.last_name || '?').charAt(0)}
                                    </div>
                                    <div>
                                        <p className="font-bold text-gray-900 dark:text-gray-100">
                                            {patient?.first_name || ''} {patient?.last_name || 'Anonymous'}
                                        </p>
                                        <p className="text-sm text-indigo-600 dark:text-indigo-400">{patient?.patient_id || 'N/A'}</p>
                                        <div className="flex flex-col gap-0.5">
                                            <p className="text-xs text-gray-500">{patient?.phone || 'No phone'}</p>
                                            {patient?.wallet_balance !== undefined && (
                                                <p className="text-xs font-black text-emerald-600 dark:text-emerald-400 flex items-center mt-1">
                                                    <CreditCard className="h-3.5 w-3.5 mr-1" />
                                                    Wallet Bal: {currency}{parseFloat(patient.wallet_balance.toString() || '0').toLocaleString()}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6 border dark:border-gray-700">
                                <h3 className="text-sm font-bold text-gray-500 uppercase tracking-widest border-b pb-2 mb-4 dark:border-gray-700">
                                    Tests Ordered ({orders.length})
                                </h3>
                                <div className="space-y-3">
                                    {orders?.map((order) => (
                                        <div key={order.id} className="p-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg border dark:border-gray-700">
                                            <div className="flex items-center justify-between">
                                                <div className="flex items-center">
                                                    <FlaskConical className="h-5 w-5 text-indigo-500 mr-3" />
                                                    <div>
                                                        <p className="font-bold text-gray-900 dark:text-gray-100">{order.test?.test_name || 'Unknown Test'}</p>
                                                        <p className="text-xs text-gray-500">{order.test?.test_code}</p>
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-3">
                                                    <div className="text-right">
                                                        {parseFloat(order.discount || '0') > 0 ? (
                                                            <>
                                                                <p className="text-sm font-black text-gray-900 dark:text-gray-100">
                                                                    {currency}{(parseFloat(order.price) - parseFloat(order.discount)).toLocaleString()}
                                                                </p>
                                                                <p className="text-[10px] text-gray-400">
                                                                    <span className="line-through">{currency}{parseFloat(order.price).toLocaleString()}</span>
                                                                    <span className="text-emerald-600 font-bold ml-1">(-{currency}{parseFloat(order.discount).toLocaleString()})</span>
                                                                </p>
                                                            </>
                                                        ) : (
                                                            <p className="text-sm font-bold text-gray-900 dark:text-gray-100">
                                                                {currency}{parseFloat(order.price).toLocaleString()}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <select
                                                        value={order.status}
                                                        onChange={(e: ChangeEvent<HTMLSelectElement>) => updateTestStatus(order.id, e.target.value)}
                                                        className={`text-xs font-bold rounded-md border-0 ${getStatusColor(order.status)}`}
                                                    >
                                                        <option value="pending">Pending</option>
                                                        <option value="collected">Collected</option>
                                                        <option value="processing">Processing</option>
                                                        <option value="completed">Completed</option>
                                                        <option value="cancelled">Cancelled</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div className="mt-3 pt-3 border-t dark:border-gray-700 flex items-center justify-between">
                                                {order.result ? (
                                                    <div className="flex items-center gap-4">
                                                        <div>
                                                            <span className="text-xs text-gray-500">Result:</span>
                                                            <span className={`ml-2 font-bold whitespace-pre-wrap ${order.result.is_abnormal ? 'text-red-600' : 'text-green-600'}`}>
                                                                {(order.result.result_value || '').replace(/ \((High|Low)\)/, '')}
                                                                {order.result.units && <span className="text-xs text-gray-500 ml-1 whitespace-nowrap">{order.result.units}</span>}
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center gap-2 flex-wrap">
                                                            {auth?.user?.lab?.show_amended_indicator !== false && order.result.is_amended && (
                                                                <span className="flex items-center text-[10px] font-black text-amber-800 bg-amber-100 dark:bg-amber-900/30 dark:text-amber-300 px-2 py-0.5 rounded uppercase tracking-wide">
                                                                    Amended · Rev {order.result.revision || 1}
                                                                </span>
                                                            )}
                                                            {order.result.verified_at && (
                                                                <span className="flex items-center text-[10px] font-bold text-green-600 bg-green-50 dark:bg-green-900/20 px-2 py-0.5 rounded">
                                                                    <CheckCircle className="h-3 w-3 mr-1" /> VERIFIED
                                                                </span>
                                                            )}
                                                            {!order.result.verified_at && order.result.printed_at && (
                                                                <span className="flex items-center text-[10px] font-bold text-slate-600 bg-slate-100 px-2 py-0.5 rounded">
                                                                    Printed
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-gray-400 italic">No result entered</span>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => openResultModal(order)}
                                                    className={`flex items-center text-xs font-bold transition-colors ${
                                                        isResultLocked(order.result)
                                                            ? 'text-amber-700 hover:text-amber-900 dark:text-amber-400'
                                                            : 'text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300'
                                                    }`}
                                                >
                                                    <Edit3 className="h-3.5 w-3.5 mr-1" />
                                                    {!order.result
                                                        ? 'Enter Result'
                                                        : isResultLocked(order.result)
                                                          ? 'Amend Result'
                                                          : 'Edit Result'}
                                                </button>
                                            </div>
                                            {(() => {
                                                const resObj = order.result;
                                                if (!resObj) return null;
                                                const hasDetails = resObj.subtest_results || (resObj.sensitivities && resObj.sensitivities.length > 0) || (resObj.culture_isolates && resObj.culture_isolates.length > 0);
                                                if (!hasDetails) return null;
                                                return (
                                                    <div className="mt-3 pl-4 border-l-2 border-indigo-200 dark:border-indigo-800 space-y-2 py-1 bg-white/50 dark:bg-gray-800/30 rounded-r p-2">
                                                        {/* Subtests */}
                                                        {resObj.subtest_results && Object.keys(resObj.subtest_results).length > 0 && (
                                                            <div className="space-y-1">
                                                                <p className="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Subtest Results</p>
                                                                <div className="grid grid-cols-1 gap-1 text-xs">
                                                                    {Object.keys(resObj.subtest_results).map((key) => {
                                                                        const sub = resObj.subtest_results[key];
                                                                        return (
                                                                            <div key={key} className="flex justify-between items-center py-1 border-b border-gray-100 dark:border-gray-800/30 last:border-b-0">
                                                                                <span className="text-gray-600 dark:text-gray-400">{sub.name}:</span>
                                                                                <div className="flex items-center gap-2">
                                                                                    <span className={`font-bold ${sub.is_abnormal ? 'text-red-600' : 'text-gray-900 dark:text-gray-100'}`}>
                                                                                        {sub.value} {sub.units}
                                                                                    </span>
                                                                                    {sub.reference_range && (
                                                                                        <span className="text-[10px] text-gray-400">({sub.reference_range})</span>
                                                                                    )}
                                                                                </div>
                                                                            </div>
                                                                        );
                                                                    })}
                                                                </div>
                                                            </div>
                                                        )}

                                                        {/* Culture Isolates */}
                                                        {resObj.culture_isolates && resObj.culture_isolates.length > 0 && (
                                                            <div className="space-y-1 pt-1 border-t border-gray-100 dark:border-gray-800/30">
                                                                <p className="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Organism(s) Isolated</p>
                                                                <ul className="list-disc pl-4 text-xs text-gray-700 dark:text-gray-300">
                                                                    {resObj.culture_isolates.map((isolate: any, idx: number) => (
                                                                        <li key={idx} className="font-bold italic">{isolate.isolate_name || isolate.organism_name || isolate}</li>
                                                                    ))}
                                                                </ul>
                                                            </div>
                                                        )}

                                                        {/* Sensitivities */}
                                                        {resObj.sensitivities && resObj.sensitivities.length > 0 && (
                                                            <div className="space-y-1 pt-1 border-t border-gray-100 dark:border-gray-800/30">
                                                                <p className="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Antibiotic Sensitivity Ledger</p>
                                                                <div className="grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                                                                    {resObj.sensitivities.map((s: any, idx: number) => (
                                                                        <div key={idx} className="flex justify-between py-0.5 border-b border-dashed border-gray-100 dark:border-gray-800/30">
                                                                            <span className="text-gray-600 dark:text-gray-400">{s.antibiotic}:</span>
                                                                            <span className={`font-bold ${
                                                                                s.sensitivity?.toLowerCase() === 'sensitive' || s.interpretation?.toLowerCase() === 'sensitive' ? 'text-green-600' :
                                                                                s.sensitivity?.toLowerCase() === 'intermediate' || s.interpretation?.toLowerCase() === 'intermediate' ? 'text-yellow-600' :
                                                                                'text-red-600'
                                                                            }`}>
                                                                                {s.sensitivity || s.interpretation || 'Resistant'}
                                                                            </span>
                                                                        </div>
                                                                    ))}
                                                                </div>
                                                            </div>
                                                        )}
                                                    </div>
                                                );
                                            })()}
                                        </div>
                                    ))}
                                </div>
                            </div>

                            {notes && (
                                <div className="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6 border dark:border-gray-700">
                                    <h3 className="text-sm font-bold text-gray-500 uppercase tracking-widest border-b pb-2 mb-4 dark:border-gray-700">
                                        Order Notes
                                    </h3>
                                    <SafeHtml
                                        className="text-gray-700 dark:text-gray-300 text-sm prose dark:prose-invert max-w-none"
                                        html={notes || ''}
                                    />
                                </div>
                            )}
                        </div>

                        <div className="space-y-6">
                            <div className="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6 border dark:border-gray-700">
                                <h3 className="text-sm font-bold text-gray-500 uppercase tracking-widest border-b pb-2 mb-4 dark:border-gray-700">
                                    Payment Summary
                                </h3>

                                <div className="space-y-3">
                                    <div className="flex justify-between items-center text-sm">
                                        <span className="text-gray-500">Subtotal:</span>
                                        <span className="font-bold text-gray-900 dark:text-gray-100">{currency}{summary.totalPrice.toLocaleString()}
                                        </span>
                                    </div>
                                    {summary.totalDiscount > 0 && (
                                        <div className="flex justify-between items-center text-sm">
                                            <span className="text-gray-500 flex items-center">
                                                <Percent className="h-3 w-3 mr-1" />
                                                Discount:
                                            </span>
                                            <span className="font-bold text-green-600">-{currency}{summary.totalDiscount.toLocaleString()}
                                            </span>
                                        </div>
                                    )}
                                    <div className="flex justify-between items-center text-sm border-t pt-2 dark:border-gray-700">
                                        <span className="text-gray-700 dark:text-gray-300 font-bold">Total Payable:</span>
                                        <span className="font-black text-indigo-600 dark:text-indigo-400">{currency}{(summary.totalPrice - summary.totalDiscount).toLocaleString()}
                                        </span>
                                    </div>
                                    <div className="flex justify-between items-center text-sm">
                                        <span className="text-gray-500 flex items-center">
                                            <CreditCard className="h-3 w-3 mr-1" />
                                            Amount Paid:
                                        </span>
                                        <span className="font-bold text-green-600">
                                            {currency}{summary.totalPaid.toLocaleString()}
                                        </span>
                                    </div>

                                    <div className={`p-3 rounded-lg flex justify-between items-center border ${summary.balance > 0
                                        ? 'bg-red-50 dark:bg-red-900/20 border-red-100 dark:border-red-800 text-red-800 dark:text-red-400'
                                        : 'bg-green-50 dark:bg-green-900/20 border-green-100 dark:border-green-800 text-green-800 dark:text-green-400'
                                        }`}>
                                        <span className="text-xs font-bold uppercase">Balance:</span>
                                        <span className="font-black text-lg">{currency}{summary.balance.toLocaleString()}</span>
                                    </div>
                                </div>

                                <div className="mt-4 flex items-center justify-between">
                                    <span className="text-xs font-bold text-gray-500 uppercase">Status</span>
                                    <span className={`px-2 py-1 rounded-full text-xs font-black uppercase tracking-wider ${getPaymentStatusColor(overallPaymentStatus)}`}>
                                        {overallPaymentStatus}
                                    </span>
                                </div>

                                {summary.balance > 0 && (
                                    <PrimaryButton
                                        className="w-full mt-4 justify-center"
                                        onClick={() => setShowPaymentModal(true)}
                                    >
                                        <CreditCard className="h-4 w-4 mr-2" />
                                        Record Payment
                                    </PrimaryButton>
                                )}
                            </div>

                            <div className="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6 border dark:border-gray-700 space-y-4">
                                <h3 className="text-sm font-bold text-gray-500 uppercase tracking-widest border-b pb-2 mb-3 dark:border-gray-700">
                                    Visit Details
                                </h3>
                                <div className="space-y-3">
                                    <div className="flex items-center text-sm">
                                        <Tag className="h-4 w-4 mr-2 text-gray-400" />
                                        <span className="text-gray-500 mr-2">Type:</span>
                                        <span className="font-bold text-gray-900 dark:text-gray-100 uppercase">
                                            {(orders[0]?.patient_type || patient?.patient_type) === 'hmo' ? 'HMO' : (orders[0]?.patient_type || patient?.patient_type) === 'referred' ? 'Doctor Referred' : 'Walk-in'}
                                        </span>
                                    </div>
                                    {(orders[0]?.patient_type || patient?.patient_type) === 'hmo' && (
                                        <div className="flex items-center text-sm">
                                            <Shield className="h-4 w-4 mr-2 text-gray-400" />
                                            <span className="text-gray-500 mr-2">HMO:</span>
                                            <span className="font-medium text-gray-900 dark:text-gray-100">{patient.hmo?.name}</span>
                                        </div>
                                    )}
                                    {(orders[0]?.patient_type || patient?.patient_type) === 'referred' && (
                                        <>
                                            <div className="flex items-center text-sm">
                                                <Building2 className="h-4 w-4 mr-2 text-gray-400" />
                                                <span className="text-gray-500 mr-2">Hospital:</span>
                                                <span className="font-medium text-gray-900 dark:text-gray-100">{hospital?.name}</span>
                                            </div>
                                            <div className="flex items-center text-sm">
                                                <UserCircle className="h-4 w-4 mr-2 text-gray-400" />
                                                <span className="text-gray-500 mr-2">Doctor:</span>
                                                <span className="font-medium text-gray-900 dark:text-gray-100">{doctor?.name}</span>
                                            </div>
                                        </>
                                    )}
                                    <div className="flex items-center text-sm pt-2 border-t dark:border-gray-700 mt-2">
                                        <User className="h-4 w-4 mr-2 text-indigo-400" />
                                        <span className="text-gray-500 mr-2">Created By:</span>
                                        <span className="font-bold text-indigo-600 dark:text-indigo-400">
                                            {orderedBy ? `${orderedBy.first_name} ${orderedBy.last_name}` : 'N/A'}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <Modal show={resultModalOrder !== null} onClose={closeResultModal} maxWidth="md">
                <div className="p-6">
                    <h2 className="text-lg font-bold mb-4 flex items-center gap-2">
                        <FlaskConical className="h-5 w-5 text-indigo-500" />
                        {isResultLocked(resultModalOrder?.result) ? 'Amend Result:' : 'Result for:'}{' '}
                        <span className="text-indigo-600">{resultModalOrder?.test?.test_name}</span>
                    </h2>
                    <form onSubmit={submitResult} className="space-y-4">
                        {isResultLocked(resultModalOrder?.result) && (
                            <div className="rounded-lg border border-amber-300 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-800 p-3 text-amber-900 dark:text-amber-200">
                                <div className="flex items-start gap-2">
                                    <AlertTriangle className="h-4 w-4 mt-0.5 shrink-0" />
                                    <div className="text-sm space-y-1">
                                        <p className="font-bold">This result is locked (verified and/or printed).</p>
                                        <p>
                                            Saving creates amendment <strong>Rev {(resultModalOrder?.result?.revision || 1) + 1}</strong>,
                                            keeps a snapshot of the current values, and clears verification so it must be re-verified.
                                        </p>
                                    </div>
                                </div>
                                {auth?.user?.lab?.show_amended_indicator !== false && (
                                    <div className="mt-3">
                                        <InputLabel htmlFor="amend_reason" value="Amendment Reason (required)" />
                                        <textarea
                                            id="amend_reason"
                                            className="mt-1 block w-full rounded-md border-amber-300 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:bg-gray-900 dark:border-amber-800 dark:text-gray-100"
                                            rows={3}
                                            value={data.amend_reason}
                                            onChange={(e) => setData('amend_reason', e.target.value)}
                                            required
                                            placeholder="Why is this result being corrected?"
                                        />
                                        <InputError message={errors.amend_reason} className="mt-2" />
                                    </div>
                                )}
                            </div>
                        )}

                        {!!resultModalOrder?.result?.revisions?.length && (
                            <div className="rounded-lg border border-slate-200 dark:border-slate-700 p-3 text-xs space-y-2">
                                <p className="font-bold uppercase tracking-wider text-slate-500">Amendment History</p>
                                {resultModalOrder.result.revisions.map((rev) => (
                                    <div key={rev.id} className="flex justify-between gap-3 border-b border-slate-100 dark:border-slate-800 last:border-0 pb-1">
                                        <div>
                                            <span className="font-bold">Rev {rev.revision}</span>
                                            <span className="text-slate-500"> — {rev.reason}</span>
                                        </div>
                                        <div className="text-slate-400 whitespace-nowrap">
                                            {rev.amended_by
                                                ? `${rev.amended_by.first_name} ${rev.amended_by.last_name}`
                                                : ''}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="flex gap-4 p-3 bg-gray-50 dark:bg-gray-900/50 rounded-lg border dark:border-gray-700">
                            <div className="flex-1">
                                <InputLabel htmlFor="result_value" value="Result Value" />
                                <TextInput
                                    id="result_value"
                                    className="mt-1 block w-full text-lg font-bold whitespace-pre"
                                    value={data.result_value}
                                    onChange={(e) => setData('result_value', e.target.value)}
                                    required={Object.keys(data.subtest_results).length === 0}
                                    autoFocus
                                    list="suggestions-main"
                                />
                                {resultModalOrder && suggestions?.[resultModalOrder.test_id]?.main && (
                                    <datalist id="suggestions-main">
                                        {suggestions[resultModalOrder.test_id].main.map((val: string, idx: number) => (
                                            <option key={idx} value={val} />
                                        ))}
                                    </datalist>
                                )}
                            </div>
                            <div className="flex flex-col justify-end">
                                <InputLabel value="Interpretation" className="mb-2" />
                                <div className="flex gap-2">
                                    {['Normal', 'High', 'Low'].map((opt) => (
                                        <label key={opt} className={`flex items-center px-3 py-1.5 rounded-md border cursor-pointer transition-colors ${data.interpretation === opt.toLowerCase()
                                            ? 'bg-indigo-600 border-indigo-600 text-white'
                                            : 'bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:border-indigo-400'
                                            }`}>
                                            <input
                                                type="radio"
                                                name="interpretation"
                                                className="hidden"
                                                value={opt.toLowerCase()}
                                                checked={data.interpretation === opt.toLowerCase()}
                                                onChange={(e) => setData('interpretation', e.target.value)}
                                            />
                                            <span className="text-xs font-bold">{opt}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <InputLabel htmlFor="units" value="Units" />
                                <TextInput
                                    id="units"
                                    className="mt-1 block w-full"
                                    value={data.units}
                                    onChange={(e) => setData('units', e.target.value)}
                                />
                            </div>
                            <div>
                                <InputLabel htmlFor="reference_range" value="Reference Range" />
                                <TextInput
                                    id="reference_range"
                                    className="mt-1 block w-full"
                                    value={data.reference_range}
                                    onChange={(e) => setData('reference_range', e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="mt-4 p-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg space-y-4 border dark:border-gray-700">
                            <div className="flex justify-between items-center border-b pb-2">
                                <h3 className="text-xs font-bold text-gray-500 uppercase tracking-widest">Result Parameters / Details</h3>
                                <button
                                    type="button"
                                    onClick={addExtraSubtest}
                                    className="text-[10px] font-bold text-indigo-600 flex items-center hover:text-indigo-800"
                                >
                                    <Plus className="h-3 w-3 mr-1" /> Add Parameter
                                </button>
                            </div>

                            <div className="space-y-4">
                                {(() => {
                                    const nameCounts: Record<string, number> = {};
                                    return Object.entries(data.subtest_results).map(([subId, res]: [string, any]) => {
                                        const isCustom = subId.startsWith('extra-') || res.is_custom;
                                        const baseName = res.name || 'Unnamed Parameter';
                                        nameCounts[baseName] = (nameCounts[baseName] || 0) + 1;
                                        const occurrence = nameCounts[baseName];
                                        const displayName = occurrence > 1 ? `${baseName} (${occurrence})` : baseName;

                                        return (
                                            <div key={subId} className="grid grid-cols-1 gap-2 border-b dark:border-gray-800 last:border-0 pb-3 last:pb-0">
                                                <div className="flex justify-between items-center">
                                                    {isCustom ? (
                                                        <div className="flex items-center gap-2 flex-1 mr-4">
                                                            <TextInput
                                                                className="text-xs h-7 w-full font-bold"
                                                                placeholder="Parameter Name (e.g., Description)"
                                                                value={res.name}
                                                                onChange={(e) => setData('subtest_results', {
                                                                    ...data.subtest_results,
                                                                    [subId]: { ...res, name: e.target.value }
                                                                })}
                                                            />
                                                            <button
                                                                type="button"
                                                                onClick={() => removeSubtest(subId)}
                                                                className="text-red-500 hover:text-red-700"
                                                            >
                                                                <Trash2 className="h-3 w-3" />
                                                            </button>
                                                        </div>
                                                    ) : (
                                                        <div className="flex items-center gap-2">
                                                            <span className="text-sm font-medium text-gray-700 dark:text-gray-300">
                                                                {displayName}
                                                            </span>
                                                            <button
                                                                type="button"
                                                                onClick={() => addSubtestRow(subId, res.name)}
                                                                className="text-indigo-500 hover:text-indigo-700 p-1 rounded-full hover:bg-indigo-50 transition-colors"
                                                                title="Add another value for this subtest"
                                                            >
                                                                <Plus className="h-3 w-3" />
                                                            </button>
                                                        </div>
                                                    )}
                                                    {!isCustom && (
                                                        <div className="text-right">
                                                            <span className="text-[10px] text-gray-500 block">{res.reference_range} {res.units}</span>
                                                            {res.additional_ranges && res.additional_ranges.map((ar: any, ari: number) => (
                                                                <span key={ari} className="text-[9px] text-gray-400 block">{ar.label}: {ar.range} {ar.units}</span>
                                                            ))}
                                                        </div>
                                                    )}
                                                </div>
                                                <div className="flex gap-4">
                                                    <div className="flex-1">
                                                        <TextInput
                                                            className="w-full whitespace-pre"
                                                            value={res.value || ''}
                                                            onChange={(e) => setData('subtest_results', {
                                                                ...data.subtest_results,
                                                                [subId]: { ...res, value: e.target.value }
                                                            })}
                                                            placeholder="Enter result..."
                                                            list={`suggestions-sub-${subId.split('-child-')[0]}`}
                                                        />
                                                        {resultModalOrder && suggestions?.[resultModalOrder.test_id]?.sub?.[subId.split('-child-')[0]] && (
                                                            <datalist id={`suggestions-sub-${subId.split('-child-')[0]}`}>
                                                                {suggestions[resultModalOrder.test_id].sub[subId.split('-child-')[0]].map((val: string, idx: number) => (
                                                                    <option key={idx} value={val} />
                                                                ))}
                                                            </datalist>
                                                        )}
                                                    </div>
                                                    <div className="flex gap-1">
                                                        {['Normal', 'High', 'Low'].map((opt) => (
                                                            <button
                                                                key={opt}
                                                                type="button"
                                                                onClick={(e) => {
                                                                    e.preventDefault();
                                                                    setData('subtest_results', {
                                                                        ...data.subtest_results,
                                                                        [subId]: {
                                                                            ...res,
                                                                            interpretation: opt.toLowerCase(),
                                                                            is_abnormal: opt.toLowerCase() !== 'normal'
                                                                        }
                                                                    });
                                                                }}
                                                                className={`px-2 py-1 rounded text-[10px] font-bold border transition-colors ${res.interpretation === opt.toLowerCase()
                                                                    ? (opt === 'Normal' ? 'bg-green-600 border-green-600 text-white' : 'bg-red-600 border-red-600 text-white')
                                                                    : 'bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800'
                                                                    }`}
                                                            >
                                                                {opt[0]}
                                                            </button>
                                                        ))}
                                                    </div>
                                                </div>
                                                {res.child_results && res.child_results.map((child: any, childIndex: number) => (
                                                    <div key={`${subId}-child-${childIndex}`} className="flex gap-4 pl-8 mt-2 relative">
                                                        <div className="absolute left-4 top-1/2 w-3 h-px bg-gray-300 dark:bg-gray-600"></div>
                                                        <div className="absolute left-4 top-0 bottom-1/2 w-px bg-gray-300 dark:bg-gray-600"></div>
                                                        <div className="flex-1">
                                                            <TextInput
                                                                className="w-full h-8 text-sm whitespace-pre"
                                                                value={child.value || ''}
                                                                onChange={(e) => {
                                                                    const updated = { ...data.subtest_results };
                                                                    updated[subId].child_results[childIndex].value = e.target.value;
                                                                    setData('subtest_results', updated);
                                                                }}
                                                                placeholder="Enter additional result..."
                                                            />
                                                        </div>
                                                        <div className="flex gap-1 items-center">
                                                            {['Normal', 'High', 'Low'].map((opt) => (
                                                                <button
                                                                    key={opt}
                                                                    type="button"
                                                                    onClick={(e) => {
                                                                        e.preventDefault();
                                                                        const updated = { ...data.subtest_results };
                                                                        updated[subId].child_results[childIndex].interpretation = opt.toLowerCase();
                                                                        updated[subId].child_results[childIndex].is_abnormal = opt.toLowerCase() !== 'normal';
                                                                        setData('subtest_results', updated);
                                                                    }}
                                                                    className={`px-2 py-1 rounded text-[10px] font-bold border transition-colors ${child.interpretation === opt.toLowerCase()
                                                                        ? (opt === 'Normal' ? 'bg-green-600 border-green-600 text-white' : 'bg-red-600 border-red-600 text-white')
                                                                        : 'bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800'
                                                                        }`}
                                                                >
                                                                    {opt[0]}
                                                                </button>
                                                            ))}
                                                            <button
                                                                type="button"
                                                                onClick={() => removeChildResult(subId, childIndex)}
                                                                className="ml-2 text-red-500 hover:text-red-700"
                                                            >
                                                                <Trash2 className="h-3 w-3" />
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        );
                                    });
                                })()}

                                {Object.keys(data.subtest_results).length === 0 && !resultModalOrder?.test?.has_subtests && (
                                    <p className="text-[10px] text-gray-400 italic text-center py-2">Click "Add Parameter" to add multiple result fields.</p>
                                )}
                            </div>
                        </div>

                        <div className="mt-4 space-y-4 border-t dark:border-gray-700 pt-4">
                            <div>
                                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <InputLabel htmlFor="notes" value="General Notes / Interpretation" className="text-xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-300" />
                                    <p className="text-[11px] text-gray-500 dark:text-gray-400">
                                        Drag the bottom edge to resize · use fullscreen for long notes
                                    </p>
                                </div>
                                <div className="overflow-hidden rounded-lg border-2 border-gray-300 bg-white shadow-sm focus-within:border-indigo-500 focus-within:ring-2 focus-within:ring-indigo-500/30 dark:border-gray-500 dark:bg-gray-950 dark:focus-within:border-indigo-400">
                                    <Editor
                                        id="notes"
                                        tinymceScriptSrc="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.3/tinymce.min.js"
                                        value={data.notes}
                                        onEditorChange={(content: string) => setData('notes', content)}
                                        init={{
                                            min_height: 260,
                                            height: 320,
                                            max_height: 720,
                                            resize: true,
                                            menubar: false,
                                            branding: false,
                                            statusbar: true,
                                            relative_urls: false,
                                            remove_script_host: true,
                                            convert_urls: false,
                                            placeholder: 'Enter clinical notes, interpretation, or comments…',
                                            images_upload_handler: (blobInfo: any, progress: any) => new Promise((resolve, reject) => {
                                                const formData = new FormData();
                                                formData.append('file', blobInfo.blob(), blobInfo.filename());

                                                // Make sure we use the globally configured axios instance
                                                // @ts-ignore
                                                const httpClient = window.axios;

                                                httpClient.post(route('test-results.upload-image'), formData, {
                                                    headers: { 'Content-Type': 'multipart/form-data' },
                                                    onUploadProgress: (e: any) => progress(e.loaded / e.total * 100)
                                                }).then((response: any) => {
                                                    resolve(response.data.location);
                                                }).catch((error: any) => {
                                                    reject('Image upload failed: ' + (error.response?.data?.message || error.response?.data?.error || error.message));
                                                });
                                            }),
                                            image_list: route('test-results.images-list'),
                                            plugins: [
                                                'advlist', 'autolink', 'lists', 'link', 'image', 'charmap', 'preview',
                                                'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen',
                                                'insertdatetime', 'media', 'table', 'help', 'wordcount', 'autoresize'
                                            ],
                                            toolbar: 'undo redo | blocks | ' +
                                                'bold italic forecolor backcolor | alignleft aligncenter ' +
                                                'alignright alignjustify | bullist numlist outdent indent | ' +
                                                'removeformat | link image | fullscreen | help',
                                            autoresize_bottom_margin: 12,
                                            autoresize_overflow_padding: 8,
                                            content_style: (typeof document !== 'undefined' && document.documentElement.classList.contains('dark'))
                                                ? 'html,body{background:#030712!important;color:#f3f4f6!important;} body{font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.55;padding:12px;} a{color:#93c5fd;} table{border-color:#4b5563;} p{margin:0 0 .75em;}'
                                                : 'html,body{background:#ffffff!important;color:#111827!important;} body{font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.55;padding:12px;} a{color:#1d4ed8;} p{margin:0 0 .75em;}',
                                            skin: (typeof document !== 'undefined' && document.documentElement.classList.contains('dark')) ? 'oxide-dark' : 'oxide',
                                            content_css: (typeof document !== 'undefined' && document.documentElement.classList.contains('dark')) ? 'dark' : 'default',
                                        }}
                                    />
                                </div>
                            </div>

                            {/* Sensitivity Selection */}
                            {resultModalOrder?.test?.has_sensitivity && (
                                <div className="bg-white dark:bg-gray-800 p-4 rounded-lg border dark:border-gray-700 shadow-sm">
                                    <div className="flex items-center gap-2 mb-3">
                                        <Activity className="h-4 w-4 text-indigo-500" />
                                        <h4 className="text-xs font-bold text-gray-500 uppercase tracking-widest">Sensitivities</h4>
                                    </div>
                                    <div className="flex gap-2">
                                        <input
                                            type="text"
                                            list="sensitivities-list"
                                            value={sensitivityInput}
                                            onChange={(e) => setSensitivityInput(e.target.value)}
                                            className="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm sm:text-sm"
                                            placeholder="Type or select sensitivity..."
                                        />
                                        <datalist id="sensitivities-list">
                                            {sensitivities && [...sensitivities].sort((a, b) => a.name.localeCompare(b.name)).map((s: any) => (
                                                <option key={s.id} value={s.name} />
                                            ))}
                                        </datalist>
                                        <SecondaryButton onClick={() => {
                                            const selected = sensitivities.find(s => s.name === sensitivityInput);
                                            if (selected && !data.sensitivities.some((s: any) => s.id === selected.id)) {
                                                setData('sensitivities', [...data.sensitivities, { ...selected }]);
                                                setSensitivityInput('');
                                            }
                                        }}>
                                            Add
                                        </SecondaryButton>
                                    </div>

                                    {data.sensitivities.length > 0 && (
                                        <div className="mt-4 space-y-3 border-t dark:border-gray-700 pt-4">
                                            <span className="text-[9px] font-bold text-gray-400 uppercase">Enter Values for Selected Sensitivities:</span>
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                {data.sensitivities.map((s: any, idx) => (
                                                    <div key={idx} className="flex items-center gap-2 p-2 bg-gray-50 dark:bg-gray-900/50 rounded-md border dark:border-gray-700">
                                                        <div className="flex-1 min-w-0">
                                                            <p className="text-[10px] font-bold text-gray-700 dark:text-gray-300 truncate">{s.name}</p>
                                                        </div>
                                                        <TextInput
                                                            className="h-8 w-24 text-[10px]"
                                                            placeholder={s.type === 'number' ? "# of +" : "Value"}
                                                            value={s.value || ''}
                                                            onChange={(e) => {
                                                                const updated = [...data.sensitivities];
                                                                updated[idx].value = e.target.value;
                                                                setData('sensitivities', updated);
                                                            }}
                                                            type={s.type === 'number' ? 'number' : 'text'}
                                                            min={s.type === 'number' ? "0" : undefined}
                                                        />
                                                        <div className="w-12 text-center">
                                                            <span className="text-[10px] font-mono font-black text-indigo-600 dark:text-indigo-400">
                                                                {s.type === 'number' ? (parseInt(s.value) === 0 ? '[R]' : `[${'+'.repeat(Math.max(0, parseInt(s.value) || 0))}]`) : `[${s.value || '---'}]`}
                                                            </span>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setData('sensitivities', data.sensitivities.filter((_: any, i: number) => i !== idx));
                                                            }}
                                                            className="text-red-500 hover:text-red-700 ml-1"
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </button>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Culture Isolate Selection */}
                            {resultModalOrder?.test?.has_culture_isolate && (
                                <div className="bg-white dark:bg-gray-800 p-4 rounded-lg border dark:border-gray-700 shadow-sm mt-4">
                                    <div className="flex items-center gap-2 mb-3">
                                        <TestTube className="h-4 w-4 text-indigo-500" />
                                        <h4 className="text-xs font-bold text-gray-500 uppercase tracking-widest">Culture Isolates</h4>
                                    </div>
                                    <div className="flex gap-2">
                                        <select
                                            className="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm sm:text-sm"
                                            onChange={(e) => {
                                                const selectedId = parseInt(e.target.value);
                                                if (!selectedId) return;
                                                const selected = cultureIsolates.find(i => i.id === selectedId);
                                                if (selected && !data.culture_isolates.some((i: any) => i.id === selected.id)) {
                                                    setData('culture_isolates', [...data.culture_isolates, { ...selected }]);
                                                }
                                                e.target.value = "";
                                            }}
                                        >
                                            <option value="">Select a culture isolate...</option>
                                            {cultureIsolates && [...cultureIsolates].sort((a, b) => a.name.localeCompare(b.name)).map((i: any) => (
                                                <option key={i.id} value={i.id}>{i.name} {i.parasite_name ? `(${i.parasite_name})` : ''}</option>
                                            ))}
                                        </select>
                                    </div>

                                    {data.culture_isolates.length > 0 && (
                                        <div className="mt-4 space-y-3 border-t dark:border-gray-700 pt-4">
                                            <span className="text-[9px] font-bold text-gray-400 uppercase">Selected Isolates:</span>
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                {data.culture_isolates.map((i: any, idx) => (
                                                    <div key={idx} className="flex items-center gap-2 p-2 bg-gray-50 dark:bg-gray-900/50 rounded-md border dark:border-gray-700">
                                                        <div className="flex-1 min-w-0">
                                                            <p className="text-xs font-bold text-gray-700 dark:text-gray-300 truncate">{i.name}</p>
                                                            {i.parasite_name && <p className="text-[10px] text-gray-500 italic">{i.parasite_name}</p>}
                                                        </div>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setData('culture_isolates', data.culture_isolates.filter((_: any, index: number) => index !== idx));
                                                            }}
                                                            className="text-red-500 hover:text-red-700 ml-1"
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </button>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}

                            <div className="flex justify-end gap-2 pt-2">
                                <SecondaryButton onClick={closeResultModal}>Cancel</SecondaryButton>
                                <PrimaryButton
                                    disabled={
                                        processing ||
                                        (
                                            isResultLocked(resultModalOrder?.result)
                                            && auth?.user?.lab?.show_amended_indicator !== false
                                            && !String(data.amend_reason || '').trim()
                                        )
                                    }
                                    className={isResultLocked(resultModalOrder?.result) ? 'bg-amber-600 hover:bg-amber-700' : ''}
                                >
                                    {isResultLocked(resultModalOrder?.result) ? 'Save Amendment' : 'Save Result'}
                                </PrimaryButton>
                            </div>
                        </div>
                    </form>
                </div>
            </Modal>

            <Modal show={showPaymentModal} onClose={() => setShowPaymentModal(false)} maxWidth="sm">
                <div className="p-6">
                    <h2 className="text-lg font-bold mb-4">Record Payment</h2>
                    <form onSubmit={submitPayment} className="space-y-4">
                        <div>
                            <InputLabel htmlFor="pay_amount" value="Amount" />
                            <TextInput
                                id="pay_amount"
                                type="number"
                                className="mt-1 block w-full"
                                value={paymentForm.data.amount_paid}
                                onChange={(e) => paymentForm.setData('amount_paid', e.target.value as any)}
                                required
                            />
                            <InputError message={paymentForm.errors.amount_paid} className="mt-2" />
                        </div>

                        <div>
                            <InputLabel htmlFor="payment_method" value="Payment Method" />
                            <select
                                id="payment_method"
                                className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                                value={paymentForm.data.payment_method}
                                onChange={(e) => paymentForm.setData('payment_method', e.target.value)}
                                required
                            >
                                <option value="Cash">Cash</option>
                                <option value="Transfer">Bank Transfer</option>
                                <option value="Card">Card / POS</option>
                                <option value="Insurance">Insurance / HMO</option>
                                {patient?.wallet_balance !== undefined && (
                                    <option value="Wallet" disabled={!isOnline}>
                                        Wallet (Bal: {currency}{parseFloat(patient.wallet_balance.toString()).toLocaleString()}) 
                                        {!isOnline ? ' - Requires Internet' : ''}
                                    </option>
                                )}
                                <option value="Cheque">Cheque</option>
                            </select>
                            {!isOnline && paymentForm.data.payment_method === 'Wallet' && (
                                <p className="text-red-500 text-xs mt-1">Wallet payments require an active internet connection to sync with the cloud.</p>
                            )}
                            <InputError message={paymentForm.errors.payment_method} className="mt-2" />
                        </div>
                        <div className="flex justify-end gap-2">
                            <SecondaryButton onClick={() => setShowPaymentModal(false)}>Cancel</SecondaryButton>
                            <PrimaryButton disabled={paymentForm.processing}>Save Payment</PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
