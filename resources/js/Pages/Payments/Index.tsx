import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { PageProps } from '@/types';
import {
    Search,
    Plus,
    Trash2,
    Eye,
    DollarSign,
    CreditCard,
    Receipt,
    CheckCircle,
    Clock,
    XCircle,
    TrendingUp,
    Wallet,
    User
} from 'lucide-react';
import { useState } from 'react';
import TextInput from '@/Components/TextInput';
import PrimaryButton from '@/Components/PrimaryButton';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { formatDate } from '@/Utils/dateUtils';
import { hasPermission } from '@/Utils/permissions';

interface Payment {
    id: number; // Might be undefined since it's grouped, use payment_id as key
    payment_id: string;
    amount_paid: number;
    payment_method: string;
    payment_date: string;
    notes: string | null;
    created_at: string;
    order_number: string;
    order_total_price?: number;
    order_total_discount?: number;
    order_total_billed?: number;
    order_total_paid?: number;
    order_balance?: number;
    order_payment_status?: 'paid' | 'partial' | 'pending' | string;
    patient?: {
        first_name: string;
        last_name: string;
    };
    tests?: Array<{
        id?: number;
        test_name: string;
        price?: number;
        discount?: number;
        net_price?: number;
    }>;
    processedBy: {
        first_name: string;
        last_name: string;
    };
}

interface PaginatedPayments {
    data: Payment[];
    total: number;
    links: any[];
}

interface Stats {
    total_collected: number;
    total_pending: number;
    completed_orders: number;
    partial_orders: number;
}

export default function Index({ auth, payments, stats, filters }: PageProps<{
    payments: PaginatedPayments;
    stats: Stats;
    filters: { search?: string, start_date?: string, end_date?: string };
}>) {
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [startDate, setStartDate] = useState(filters.start_date || '');
    const [endDate, setEndDate] = useState(filters.end_date || '');
    const [showingDetails, setShowingDetails] = useState<Payment | null>(null);
    const canViewSensitiveData = hasPermission(auth.user, 'accounting.view_sensitive');

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('payments.index'), { search: searchTerm, start_date: startDate, end_date: endDate }, { preserveState: true });
    };

    const deletePayment = (id: number) => {
        if (confirm('Are you sure you want to delete this payment record? This will revert the order status.')) {
            router.delete(route('payments.destroy', id));
        }
    };

    const formatCurrency = (amount: number) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(amount);
    };

    const resolvePaymentStatus = (payment: Payment): 'paid' | 'partial' | 'pending' => {
        const status = String(payment.order_payment_status || '').toLowerCase();
        if (status === 'paid' || status === 'partial' || status === 'pending') {
            return status;
        }
        const balance = Number(payment.order_balance ?? 0);
        const billed = Number(payment.order_total_billed ?? 0);
        const paid = Number(payment.order_total_paid ?? payment.amount_paid ?? 0);
        if (balance <= 0.009 && billed > 0) return 'paid';
        if (paid > 0) return 'partial';
        return 'pending';
    };

    const statusBadge = (payment: Payment) => {
        const status = resolvePaymentStatus(payment);
        if (status === 'paid') {
            return {
                label: 'Paid',
                className: 'border border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
                Icon: CheckCircle,
            };
        }
        if (status === 'partial') {
            return {
                label: 'Partial',
                className: 'border border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200',
                Icon: Clock,
            };
        }
        return {
            label: 'Pending',
            className: 'border border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300',
            Icon: XCircle,
        };
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Billing & Payments</h2>}
        >
            <Head title="Payments" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    {/* Summary Cards — only for View Sensitive Financial Data */}
                    {canViewSensitiveData && (
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div className="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border dark:border-gray-700">
                                <div className="flex items-center justify-between mb-2">
                                    <DollarSign className="h-5 w-5 text-green-500" />
                                    <span className="text-xs font-bold text-gray-400 uppercase">Total Collected</span>
                                </div>
                                <div className="text-2xl font-black text-gray-900 dark:text-white">
                                    {formatCurrency(stats.total_collected)}
                                </div>
                            </div>
                            <div className="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border dark:border-gray-700">
                                <div className="flex items-center justify-between mb-2">
                                    <Clock className="h-5 w-5 text-yellow-500" />
                                    <span className="text-xs font-bold text-gray-400 uppercase">Total Pending</span>
                                </div>
                                <div className="text-2xl font-black text-gray-900 dark:text-white">
                                    {formatCurrency(stats.total_pending)}
                                </div>
                            </div>
                            <div className="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border dark:border-gray-700">
                                <div className="flex items-center justify-between mb-2">
                                    <CheckCircle className="h-5 w-5 text-brand-500" />
                                    <span className="text-xs font-bold text-gray-400 uppercase">Paid Orders</span>
                                </div>
                                <div className="text-2xl font-black text-gray-900 dark:text-white">
                                    {stats.completed_orders}
                                </div>
                            </div>
                            <div className="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border dark:border-gray-700">
                                <div className="flex items-center justify-between mb-2">
                                    <TrendingUp className="h-5 w-5 text-blue-500" />
                                    <span className="text-xs font-bold text-gray-400 uppercase">Partial Payments</span>
                                </div>
                                <div className="text-2xl font-black text-gray-900 dark:text-white">
                                    {stats.partial_orders}
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border dark:border-gray-700">
                        <form onSubmit={handleSearch} className="flex flex-wrap items-center gap-4 w-full">
                            <div className="relative flex-1 min-w-[200px]">
                                <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
                                <TextInput
                                    className="pl-10 w-full"
                                    placeholder="Search by Payment ID or Patient..."
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                />
                            </div>
                            <div className="flex items-center gap-2">
                                <TextInput
                                    type="date"
                                    value={startDate}
                                    onChange={(e) => setStartDate(e.target.value)}
                                    className="text-sm"
                                />
                                <span className="text-gray-500">to</span>
                                <TextInput
                                    type="date"
                                    value={endDate}
                                    onChange={(e) => setEndDate(e.target.value)}
                                    className="text-sm"
                                />
                            </div>
                            <PrimaryButton type="submit">Filter</PrimaryButton>
                        </form>
                    </div>

                    <div className="bg-white dark:bg-gray-800 rounded-xl shadow-sm border dark:border-gray-700 overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead className="bg-gray-50 dark:bg-gray-900/50">
                                <tr>
                                    <th className="px-6 py-4 text-left text-[10px] font-bold text-gray-500 uppercase tracking-wider">Payment ID</th>
                                    <th className="px-6 py-4 text-left text-[10px] font-bold text-gray-500 uppercase tracking-wider">Patient</th>
                                    <th className="px-6 py-4 text-left text-[10px] font-bold text-gray-500 uppercase tracking-wider">Amount Paid</th>
                                    <th className="px-6 py-4 text-left text-[10px] font-bold text-gray-500 uppercase tracking-wider">Method</th>
                                    <th className="px-6 py-4 text-left text-[10px] font-bold text-gray-500 uppercase tracking-wider">Date</th>
                                    <th className="px-6 py-4 text-right text-[10px] font-bold text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                {payments.data.map((payment, idx) => {
                                    const badge = statusBadge(payment);
                                    const StatusIcon = badge.Icon;
                                    const balance = Number(payment.order_balance ?? 0);
                                    const hasBalance = balance > 0.009;

                                    return (
                                    <tr key={payment.payment_id || idx} className="hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors group">
                                        <td className="px-6 py-4 whitespace-nowrap">
                                            <div className="font-mono text-sm font-bold text-brand-500 dark:text-brand-400">
                                                {payment.payment_id}
                                            </div>
                                            <div className="text-[10px] text-gray-500">Ref: {payment.order_number || 'N/A'}</div>
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap">
                                            <div className="text-sm font-bold text-gray-900 dark:text-gray-100">
                                                {payment.patient?.first_name || 'Unknown'} {payment.patient?.last_name || ''}
                                            </div>
                                            <div className="text-[10px] text-gray-500 truncate max-w-[200px]">
                                                {payment.tests?.map(t => t?.test_name || 'Deleted Test').join(', ') || 'N/A'}
                                            </div>
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-sm">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-black text-slate-900 dark:text-slate-100">
                                                    {formatCurrency(Number(payment.amount_paid))}
                                                </span>
                                                <span className={`inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide ${badge.className}`}>
                                                    <StatusIcon className="h-3 w-3" />
                                                    {badge.label}
                                                </span>
                                            </div>
                                            <div className={`mt-1 text-[11px] font-semibold ${hasBalance ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500 dark:text-slate-400'}`}>
                                                Bal: {formatCurrency(balance)}
                                            </div>
                                            {payment.order_total_billed !== undefined && (
                                                <div className="mt-0.5 flex flex-wrap items-center gap-1 text-[10px] text-slate-500 dark:text-slate-400">
                                                    <span>Billed {formatCurrency(Number(payment.order_total_billed))}</span>
                                                    {Number(payment.order_total_discount) > 0 && (
                                                        <span className="rounded px-1 py-0.5 font-semibold bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                                                            −{formatCurrency(Number(payment.order_total_discount))}
                                                        </span>
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap">
                                            <span className="flex items-center text-xs text-gray-600 dark:text-gray-400">
                                                {payment.payment_method === 'Cash' ? <DollarSign className="h-3 w-3 mr-1" /> : <CreditCard className="h-3 w-3 mr-1" />}
                                                {payment.payment_method}
                                            </span>
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-xs text-gray-500">
                                            {formatDate(payment.payment_date)}
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-right">
                                            <div className="flex justify-end gap-1">
                                                <button
                                                    onClick={() => setShowingDetails(payment)}
                                                    className="p-1.5 rounded hover:bg-white dark:hover:bg-gray-700 text-gray-400 hover:text-brand-500"
                                                >
                                                    <Eye className="h-4 w-4" />
                                                </button>
                                                <button
                                                    onClick={() => deletePayment(payment.id)}
                                                    className="p-1.5 rounded hover:bg-white dark:hover:bg-gray-700 text-gray-400 hover:text-red-600"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                        {payments.data.length === 0 && (
                            <div className="py-16 text-center">
                                <Wallet className="h-12 w-12 text-gray-300 mx-auto mb-4" />
                                <p className="text-gray-500 italic font-medium">No transactions recorded yet.</p>
                            </div>
                        )}
                    </div>
                    
                    {/* Render Pagination component here */}
                    <div className="flex justify-center mt-4 pb-4">
                        <nav className="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                            {payments.links.map((link, idx) => (
                                <a
                                    key={idx}
                                    href={link.url || '#'}
                                    className={`relative inline-flex items-center px-4 py-2 border text-sm font-medium ${
                                        link.active
                                            ? 'z-10 bg-brand-50 border-brand-500 text-brand-500'
                                            : 'bg-white border-gray-300 text-gray-500 hover:bg-gray-50'
                                    } ${!link.url ? 'opacity-50 cursor-not-allowed' : ''}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ))}
                        </nav>
                    </div>
                </div>
            </div>

            {/* Details Modal */}
            <Modal show={showingDetails !== null} onClose={() => setShowingDetails(null)}>
                <style>
                    {`
                    @page {
                        size: 80mm auto;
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
                        /* Hide the main app background */
                        #app {
                            display: none !important;
                        }
                        
                        /* Reset the modal container so it prints correctly */
                        #modal {
                            position: static !important;
                            display: block !important;
                            background: transparent !important;
                            padding: 0 !important;
                            margin: 0 !important;
                        }

                        /* Hide the modal backdrop (first child) */
                        #modal > div:first-child {
                            display: none !important;
                        }

                        /* Reset the modal panel wrapper */
                        #modal .max-h-\\[90vh\\] {
                            max-height: none !important;
                            overflow: visible !important;
                            box-shadow: none !important;
                            border-radius: 0 !important;
                            margin: 0 !important;
                            padding: 0 !important;
                            width: 100% !important;
                            max-width: none !important;
                        }

                        #printable-receipt {
                            width: 100% !important;
                            max-width: 80mm !important;
                            margin: 0 auto !important;
                            padding: 8mm 4mm !important;
                            background: white !important;
                            color: black !important;
                            font-family: monospace, sans-serif !important;
                        }
                    }
                    `}
                </style>
                <div id="printable-receipt" className="p-6 print:p-0 print:text-black print:bg-white print:w-full print:max-w-[80mm] print:mx-auto">
                    
                    {/* Print-only Lab Header */}
                    <div className="hidden print:block text-center mb-4 border-b border-dashed border-black pb-4">
                        <div className="font-black text-base uppercase">{auth?.user?.lab?.name || 'Laboratory'}</div>
                        <div className="text-[13px] mt-1">{auth?.user?.lab?.address}</div>
                        <div className="text-[13px]">{auth?.user?.lab?.phone}</div>
                        <div className="text-[14px] mt-2 font-bold uppercase tracking-widest">Payment Receipt</div>
                    </div>

                    <h2 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-6 flex items-center print:hidden">
                        <Receipt className="mr-2 h-5 w-5 text-brand-500" />
                        Transaction Receipt: {showingDetails?.payment_id}
                    </h2>
                    
                    <div className="hidden print:flex justify-between items-center text-[12px] font-bold mb-4">
                        <span>Receipt No:</span>
                        <span>{showingDetails?.payment_id}</span>
                    </div>

                    <div className="space-y-6 print:space-y-3">
                        <div className="bg-gray-50 dark:bg-gray-900/50 p-6 rounded-xl border border-dashed dark:border-gray-700 print:bg-transparent print:p-0 print:border-none print:rounded-none">
                            <div className="flex justify-between items-start mb-6 pb-6 border-b border-dashed dark:border-gray-700 print:mb-3 print:pb-3 print:border-black">
                                <div>
                                    <div className="text-[10px] font-bold text-gray-400 uppercase mb-1 print:text-black print:text-[12px]">Patient Name</div>
                                    <div className="text-lg font-black text-gray-900 dark:text-white uppercase print:text-base print:text-black">
                                        {showingDetails?.patient?.first_name} {showingDetails?.patient?.last_name}
                                    </div>
                                </div>
                                <div className="text-right">
                                    <div className="text-[10px] font-bold text-gray-400 uppercase mb-1 print:text-black print:text-[12px]">Date Paid</div>
                                    <div className="text-sm font-bold text-gray-800 dark:text-gray-200 print:text-[13px] print:text-black">
                                        {showingDetails && new Date(showingDetails.payment_date).toLocaleDateString()}
                                    </div>
                                </div>
                            </div>

                            <div className="space-y-4 print:space-y-2">
                                <div className="flex flex-col bg-white dark:bg-gray-800 p-3 rounded-lg border dark:border-gray-700 print:bg-transparent print:border-none print:p-0">
                                    <span className="text-sm font-bold text-gray-500 print:text-black print:text-[13px] mb-1">Services rendered:</span>
                                    <div className="divide-y divide-gray-100 dark:divide-gray-700">
                                        {showingDetails?.tests?.map((t, idx) => (
                                            <div key={idx} className="flex justify-between py-1 text-sm">
                                                <span className="font-medium text-gray-800 dark:text-gray-200 print:text-black">{t?.test_name || 'Deleted Test'}</span>
                                                {t?.price !== undefined && (
                                                    <span className="text-gray-600 dark:text-gray-400 print:text-black">
                                                        {Number(t.discount) > 0 ? (
                                                            <>
                                                                <span className="line-through text-xs mr-1 text-gray-400 print:text-gray-600">{formatCurrency(t.price)}</span>
                                                                <span className="font-bold text-gray-900 dark:text-gray-100 print:text-black">{formatCurrency(t.net_price ?? (t.price - (t.discount || 0)))}</span>
                                                            </>
                                                        ) : (
                                                            formatCurrency(t.price)
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                    {Number(showingDetails?.order_total_discount) > 0 && (
                                        <div className="flex justify-between pt-2 border-t border-dashed mt-2 text-xs font-bold text-purple-600 print:text-black">
                                            <span>Total Discount:</span>
                                            <span>-{formatCurrency(Number(showingDetails?.order_total_discount))}</span>
                                        </div>
                                    )}
                                    {showingDetails?.order_total_billed !== undefined && (
                                        <div className="flex justify-between pt-1 text-xs font-bold text-gray-700 dark:text-gray-300 print:text-black">
                                            <span>Net Billed:</span>
                                            <span>{formatCurrency(Number(showingDetails?.order_total_billed))}</span>
                                        </div>
                                    )}
                                </div>
                                <div className="flex justify-between items-center bg-green-50 dark:bg-green-900/20 p-4 rounded-lg border border-green-100 dark:border-green-800 print:bg-transparent print:border-none print:border-y print:border-black print:border-dashed print:py-2 print:px-0 print:my-3">
                                    <span className="text-sm font-black text-green-800 dark:text-green-300 uppercase print:text-black print:text-[14px]">Amount Paid:</span>
                                    <span className="text-xl font-black text-green-600 print:text-black print:text-base">{showingDetails && formatCurrency(Number(showingDetails.amount_paid))}</span>
                                </div>
                                {showingDetails && (
                                    <div className="flex flex-wrap items-center justify-between gap-2 p-3 rounded-lg border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900/40 print:bg-transparent print:border-none print:p-0">
                                        <div>
                                            <div className={`text-[11px] font-semibold print:text-black ${
                                                Number(showingDetails.order_balance ?? 0) > 0.009
                                                    ? 'text-rose-600 dark:text-rose-400'
                                                    : 'text-slate-600 dark:text-slate-300'
                                            }`}>
                                                Bal: {formatCurrency(Number(showingDetails.order_balance ?? 0))}
                                            </div>
                                        </div>
                                        <span className={`inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide print:border print:border-black ${statusBadge(showingDetails).className}`}>
                                            {statusBadge(showingDetails).label}
                                        </span>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-4 text-[11px] text-gray-500 uppercase tracking-wider font-bold print:mt-6 print:text-black print:text-[11px] print:gap-2">
                        <div className="flex items-center">
                            Processed By: {showingDetails?.processedBy?.first_name || 'System'}
                        </div>
                        <div className="flex items-center text-right justify-end">
                            Method: {showingDetails?.payment_method}
                        </div>
                    </div>

                    <div className="hidden print:block text-center mt-6 pt-4 border-t border-dashed border-black text-[12px]">
                        <p>Thank you for choosing {auth?.user?.lab?.name || 'us'}!</p>
                        <p>Get well soon.</p>
                    </div>

                    <div className="mt-8 flex justify-end gap-3 pt-6 border-t dark:border-gray-700 print:hidden">
                        <SecondaryButton onClick={() => setShowingDetails(null)}>
                            Close
                        </SecondaryButton>
                        <PrimaryButton onClick={() => window.print()}>
                            Print Receipt
                        </PrimaryButton>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
