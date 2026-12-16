import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, router, Link, usePage } from '@inertiajs/react';
import Pagination from '@/Components/Pagination';
import { PageProps } from '@/types';
import { hasPermission as userHasPermission } from '@/Utils/permissions';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import {
    DollarSign,
    ArrowUpCircle,
    ArrowDownCircle,
    Wallet,
    Calendar,
    Plus,
    Trash2,
    Edit,
    PieChart,
    Filter,
    Eye,
    EyeOff,
    Printer,
    CheckCircle,
    Percent,
    Tag
} from 'lucide-react';
import { formatDate } from '@/Utils/dateUtils';
import { FormEventHandler, useState, useEffect, Fragment } from 'react';

interface IncomeSource {
    total_amount: string | number;
    source_type: string;
    source_name: string;
}

interface Expense {
    id: number;
    amount: string | number;
    category: string;
    description: string;
    entry_date: string;
    creator: {
        first_name: string;
        last_name: string;
    };
}

interface Props extends PageProps {
    incomeSources: {
        data: IncomeSource[];
        links: any[];
    };
    expenses: {
        data: Expense[];
        links: any[];
    };
    expensesByCategory: { category: string, total_amount: number | string }[];
    totalIncome: number;
    totalWalletBalances: number;
    totalWalletSpent: number;
    totalExpenses: number;
    totalBalance: number;
    totalBilled: number;
    grossBilled?: number;
    totalDiscountGiven?: number;
    periodPaid: number;
    outstanding: number;
    outstandingOrders: {
        data: any[];
        links: any[];
    };
    filters: {
        start_date: string;
        end_date: string;
        payment_status: string;
        expense_search?: string;
        expense_start_date?: string;
        expense_end_date?: string;
    };
    expenseCategories: string[];
    doctors: { id: number, name: string }[];
    hospitals: { id: number, name: string }[];
}

export default function Index({ 
    auth, 
    incomeSources = { data: [], links: [] }, 
    expenses = { data: [], links: [] }, 
    expensesByCategory = [], 
    outstandingOrders = { data: [], links: [] }, 
    totalIncome = 0, 
    totalWalletBalances = 0, 
    totalWalletSpent = 0, 
    totalExpenses = 0, 
    totalBalance = 0, 
    totalBilled = 0, 
    grossBilled = 0,
    totalDiscountGiven = 0,
    periodPaid = 0, 
    outstanding = 0, 
    filters = { start_date: '', end_date: '', payment_status: 'All' }, 
    expenseCategories: expenseCategoriesProps = [], 
    doctors = [], 
    hospitals = [] 
}: Props) {
    const currency = auth?.user?.lab?.currency || '₦';
    const { is_native } = usePage<PageProps>().props;
    const isDesktopApp = Boolean(is_native) || Boolean(typeof window !== 'undefined' && window.somaDesktop);

    const [startDate, setStartDate] = useState(filters?.start_date || '');
    const [endDate, setEndDate] = useState(filters?.end_date || '');
    const [paymentStatus, setPaymentStatus] = useState(filters?.payment_status || 'All');
    const [expenseSearch, setExpenseSearch] = useState(filters?.expense_search || '');
    const [expenseStartDate, setExpenseStartDate] = useState(filters?.expense_start_date || filters?.start_date || '');
    const [expenseEndDate, setExpenseEndDate] = useState(filters?.expense_end_date || filters?.end_date || '');
    const [isAddingExpense, setIsAddingExpense] = useState(false);
    const canViewSensitiveData = userHasPermission(auth.user, 'accounting.view_sensitive');
    const [revealStats, setRevealStats] = useState(canViewSensitiveData);
    const [selectedSource, setSelectedSource] = useState<IncomeSource | null>(null);
    const [sourcePatients, setSourcePatients] = useState<any[]>([]);
    /** Must match the ledger query mode sent to PDF/WhatsApp (fetch_all vs payment-period). */
    const [sourceFetchAll, setSourceFetchAll] = useState(false);
    const [loadingPatients, setLoadingPatients] = useState(false);
    const [partPaymentAmount, setPartPaymentAmount] = useState('');
    const [paymentMethod, setPaymentMethod] = useState('Cash');
    const [discountPercentage, setDiscountPercentage] = useState('');
    const [expenseCategories, setExpenseCategories] = useState<string[]>(
        expenseCategoriesProps.length > 0 ? expenseCategoriesProps : ['Reagents', 'Equipment', 'Salaries', 'Utilities', 'Rent', 'Consumables', 'Marketing', 'Repairs', 'Other']
    );
    const [isAddingCategory, setIsAddingCategory] = useState(false);
    const [newCategoryName, setNewCategoryName] = useState('');
    const [editingPaymentId, setEditingPaymentId] = useState<number | null>(null);
    const [individualPaymentAmount, setIndividualPaymentAmount] = useState('');

    const [editingExpenseId, setEditingExpenseId] = useState<number | null>(null);
    const [sharingSource, setSharingSource] = useState(false);

    const [isRenamingCategoryModalOpen, setIsRenamingCategoryModalOpen] = useState(false);
    const { data: renameData, setData: setRenameData, post: postRename, processing: renaming, errors: renameErrors, reset: resetRename } = useForm({
        old_category: '',
        new_category: ''
    });

    useEffect(() => {
        if (expenseCategoriesProps.length > 0) {
            setExpenseCategories(expenseCategoriesProps);
        }
    }, [expenseCategoriesProps]);

    const canManageFinance = userHasPermission(auth.user, 'billing.manage');
    const canManageExpenses = userHasPermission(auth.user, 'expenses.manage');

    /**
     * Create/overwrite a public zip of the source PDF, then open WhatsApp with the download link.
     */
    const sourceShareParams = () => {
        if (!selectedSource) return new URLSearchParams();
        const params = new URLSearchParams({
            source_type: selectedSource.source_type,
            source_name: selectedSource.source_name,
            start_date: startDate,
            end_date: endDate,
            payment_status: paymentStatus,
        });
        if (sourceFetchAll) {
            params.set('fetch_all', '1');
        }
        return params;
    };

    const handleWhatsAppShare = async () => {
        if (!selectedSource || sharingSource) return;
        if (isDesktopApp) {
            window.alert('WhatsApp share needs the cloud app URL. On desktop, use PDF download and attach the file in WhatsApp.');
            return;
        }

        setSharingSource(true);
        const labName = auth.user?.lab?.name || 'Global Diagnostics';

        try {
            const params = sourceShareParams();
            const response = await fetch(route('accounting.share-zip') + `?${params.toString()}`);
            const data = await response.json();
            if (!response.ok || !data?.url) {
                throw new Error(data?.error || 'Zip URL missing');
            }

            const fileName = data.file_name || 'source_analysis.zip';
            const message =
                `🏥 *${data.lab_name || labName}*\n` +
                `*Financial Summary*\n\n` +
                `📎 File: ${fileName}\n` +
                `⬇️ Download report:\n${data.url}\n\n` +
                `_Sent from ${data.lab_name || labName}_`;

            window.open(`https://wa.me/?text=${encodeURIComponent(message)}`, '_blank');
        } catch (e) {
            console.error('Failed to prepare WhatsApp zip:', e);
            window.alert('Could not prepare the report file for WhatsApp. Please try PDF instead.');
        } finally {
            setSharingSource(false);
        }
    };

    /**
     * Print source ledger in a dedicated window built from data
     * (avoids blank pages from modal clone + noopener popup quirks).
     */
    const printSourceLedger = () => {
        if (!selectedSource) return;

        const escapeHtml = (value: string) =>
            String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');

        const money = (n: number) =>
            `${currency}${Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

        const rows = (sourcePatients || []).map((p: any) => {
            const gross = Number(p.price || 0);
            const disc = Number(p.discount || 0);
            const net = Math.max(0, gross - disc);
            return `<tr>
              <td>${escapeHtml(formatDate(p.ordered_at))}</td>
              <td>${escapeHtml(String(p.order_number || ''))}</td>
              <td>${escapeHtml(`${p.patient?.first_name || ''} ${p.patient?.last_name || ''}`.trim())}</td>
              <td>${escapeHtml(String(p.test?.test_name || 'N/A'))}</td>
              <td class="text-right">${money(gross)}</td>
              <td class="text-right">${disc > 0 ? `-${money(disc)}` : '-'}</td>
              <td class="text-right">${money(net)}</td>
            </tr>`;
        }).join('');

        const totalGross = (sourcePatients || []).reduce(
            (acc, curr) => acc + Number(curr.price || 0),
            0,
        );
        const totalDiscount = (sourcePatients || []).reduce(
            (acc, curr) => acc + Number(curr.discount || 0),
            0,
        );
        const totalNet = Math.max(0, totalGross - totalDiscount);
        const totalOutstanding = (sourcePatients || []).reduce((acc, curr) => {
            const net = Math.max(0, Number(curr.price || 0) - Number(curr.discount || 0));
            return acc + Math.max(0, net - Number(curr.amount_paid || 0));
        }, 0);
        const periodReceived = (sourcePatients || []).reduce(
            (acc, curr) => acc + Number(curr.period_payments || 0),
            0,
        );

        const sourceName = escapeHtml(selectedSource.source_name || 'Source');
        const sourceType = escapeHtml(selectedSource.source_type || '');
        const labName = escapeHtml(auth.user.lab?.name || 'Laboratory');
        const periodLabel = `${escapeHtml(formatDate(startDate))} to ${escapeHtml(formatDate(endDate))}`;

        // Do not use noopener — it returns null / blocks document.write in some browsers.
        const win = window.open('', '_blank', 'width=1100,height=800');
        if (!win) {
            window.alert('Please allow pop-ups to print this ledger.');
            return;
        }

        win.document.open();
        win.document.write(`<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <title>${sourceName} — Source Ledger</title>
  <style>
    @page { size: A4 landscape; margin: 0; }
    @page {
      @top-left { content: none; }
      @top-center { content: none; }
      @top-right { content: none; }
      @bottom-left { content: none; }
      @bottom-center { content: none; }
      @bottom-right { content: none; }
    }
    * { box-sizing: border-box; }
    html, body {
      margin: 0; padding: 10mm;
      font-family: system-ui, -apple-system, Segoe UI, sans-serif;
      color: #111; background: #fff; font-size: 11px;
      -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    h1 { font-size: 16px; margin: 0 0 4px; }
    .meta { color: #555; margin-bottom: 12px; font-size: 11px; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    th, td { border: 1px solid #d1d5db; padding: 5px 6px; vertical-align: top; }
    th { background: #f3f4f6; text-transform: uppercase; font-size: 9px; letter-spacing: .03em; text-align: left; }
    td.text-right, th.text-right { text-align: right; }
    .totals { margin-top: 14px; display: grid; grid-template-columns: 1fr 1fr 1fr 1fr 1fr; gap: 8px; }
    .totals div { border: 1px solid #d1d5db; padding: 8px; }
    .totals strong { display: block; font-size: 10px; text-transform: uppercase; color: #555; }
    .totals span { font-size: 14px; font-weight: 700; }
    .totals .discount span { color: #059669; }
  </style>
</head>
<body>
  <h1>${sourceName}</h1>
  <div class="meta">${sourceType} source ledger · ${periodLabel} · ${labName}</div>
  <table>
    <thead>
      <tr>
        <th>Date</th><th>Lab No</th><th>Name</th><th>Investigations</th>
        <th class="text-right">Gross</th><th class="text-right">Discount</th><th class="text-right">Net Billed</th>
      </tr>
    </thead>
    <tbody>
      ${rows || '<tr><td colspan="7" style="text-align:center;padding:16px;">No records found.</td></tr>'}
    </tbody>
  </table>
  <div class="totals">
    <div><strong>Total gross</strong><span>${money(totalGross)}</span></div>
    <div class="discount"><strong>Total discount</strong><span>-${money(totalDiscount)}</span></div>
    <div><strong>Total net billed</strong><span>${money(totalNet)}</span></div>
    <div><strong>Period received</strong><span>${money(periodReceived)}</span></div>
    <div><strong>Outstanding balance</strong><span>${money(totalOutstanding)}</span></div>
  </div>
</body>
</html>`);
        win.document.close();
        win.focus();
        setTimeout(() => {
            try {
                win.print();
            } catch (e) {
                console.error('Print failed', e);
            }
        }, 300);
    };

    const formatAmount = (amount: number | string | null | undefined) => {
        if (!revealStats) {
            return '****';
        }
        const num = Number(amount);
        if (isNaN(num)) return `${currency}0.00`;
        return `${currency}${num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    };

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        amount: '',
        category: 'Reagents',
        description: '',
        entry_date: new Date().toISOString().split('T')[0],
    });

    const handleFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('accounting.index'), {
            start_date: startDate,
            end_date: endDate,
            payment_status: paymentStatus,
            expense_search: expenseSearch,
            expense_start_date: expenseStartDate,
            expense_end_date: expenseEndDate,
        }, { preserveState: true });
    };

    const submitExpense: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('expenses.store'), {
            onSuccess: () => {
                reset();
                setIsAddingExpense(false);
            },
        });
    };

    const submitUpdateExpense: FormEventHandler = (e) => {
        e.preventDefault();
        if (!editingExpenseId) return;
        put(route('expenses.update', editingExpenseId), {
            onSuccess: () => {
                reset();
                setEditingExpenseId(null);
            },
        });
    };

    const openEditModal = (expense: Expense) => {
        setData({
            amount: expense.amount.toString(),
            category: expense.category,
            description: expense.description,
            entry_date: expense.entry_date,
        });
        clearErrors();
        setEditingExpenseId(expense.id);
    };

    const deleteExpense = (id: number) => {
        if (confirm('Are you sure you want to delete this expense record?')) {
            router.delete(route('expenses.destroy', id));
        }
    };

    const fetchSourcePatients = (source: IncomeSource, fetchAll: boolean = false) => {
        setLoadingPatients(true);
        setSourcePatients([]);
        setSourceFetchAll(fetchAll);
        const params = new URLSearchParams({
            source_type: source.source_type,
            source_name: source.source_name,
            start_date: startDate,
            end_date: endDate,
            payment_status: paymentStatus,
        });
        if (fetchAll) {
            params.set('fetch_all', '1');
        }
        fetch(route('accounting.source-patients') + `?${params.toString()}`)
            .then(res => res.json())
            .then(data => {
                setSourcePatients(data);
                setLoadingPatients(false);
            })
            .catch(err => {
                console.error(err);
                setLoadingPatients(false);
            });
    };

    const handleBatchPay = (isFullPayment = false) => {
        if (!selectedSource) return;

        const outstandingBalance = sourcePatients.reduce((acc, curr) => {
            const net = Math.max(0, Number(curr.price || 0) - Number(curr.discount || 0));
            return acc + Math.max(0, net - Number(curr.amount_paid || 0));
        }, 0);
        const amountToPay = isFullPayment ? outstandingBalance : partPaymentAmount;

        if (!amountToPay || amountToPay <= 0) {
            alert("Please enter a valid amount or ensure there is an outstanding balance.");
            return;
        }

        if (confirm(`Are you sure you want to record a payment of ${currency}${Number(amountToPay).toLocaleString()} for ${selectedSource.source_name}?`)) {
            router.post(route('accounting.batch-pay'), {
                source_type: selectedSource.source_type,
                source_name: selectedSource.source_name,
                payment_method: paymentMethod,
                fixed_amount: isFullPayment ? null : amountToPay,
                start_date: startDate,
                end_date: endDate
            }, {
                onSuccess: () => {
                    setPartPaymentAmount('');
                    fetchSourcePatients(selectedSource, true); // Refresh data instead of closing modal
                }
            });
        }
    };

    const handleApplyDiscount = () => {
        if (!selectedSource) return;

        if (!discountPercentage || Number(discountPercentage) <= 0 || Number(discountPercentage) > 100) {
            alert("Please enter a valid percentage between 0.01 and 100.");
            return;
        }

        if (confirm(`Are you sure you want to apply a ${discountPercentage}% discount to unpaid tests for ${selectedSource.source_name}?`)) {
            router.post(route('accounting.batch-discount'), {
                source_type: selectedSource.source_type,
                source_name: selectedSource.source_name,
                discount_percentage: discountPercentage,
                start_date: startDate,
                end_date: endDate
            }, {
                onSuccess: () => {
                    setDiscountPercentage('');
                    fetchSourcePatients(selectedSource, true);
                }
            });
        }
    };

    const handleIndividualPayment = (order: any) => {
        if (!individualPaymentAmount || Number(individualPaymentAmount) <= 0) return;
        if (confirm(`Record payment of ${currency}${individualPaymentAmount} for ${order.patient?.first_name || 'Patient'}?`)) {
            router.post(route('payments.store'), {
                test_order_id: order.id,
                amount_paid: individualPaymentAmount,
                payment_method: paymentMethod,
                payment_date: new Date().toISOString().split('T')[0],
                notes: 'Individual payment from accounting modal'
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    setEditingPaymentId(null);
                    setIndividualPaymentAmount('');
                    if (selectedSource) fetchSourcePatients(selectedSource, true);
                }
            });
        }
    };

    const addCategory = () => {
        if (newCategoryName.trim() && !expenseCategories.includes(newCategoryName.trim())) {
            setExpenseCategories([...expenseCategories, newCategoryName.trim()]);
            setData('category', newCategoryName.trim());
            setNewCategoryName('');
            setIsAddingCategory(false);
        }
    };

    const submitRenameCategory: FormEventHandler = (e) => {
        e.preventDefault();
        postRename(route('expenses.rename-category'), {
            onSuccess: () => {
                setIsRenamingCategoryModalOpen(false);
                resetRename();
            }
        });
    };

    const openRenameModal = () => {
        setRenameData({ old_category: expenseCategories[0] || '', new_category: '' });
        setIsRenamingCategoryModalOpen(true);
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Financial Overview & Accounting</h2>}
        >
            <Head title="Accounting" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

                    {/* Filter & Summary Bar */}
                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6">
                        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                            <form onSubmit={handleFilter} className="flex flex-wrap items-center gap-4">
                                <div className="flex items-center gap-2">
                                    <Calendar className="h-4 w-4 text-gray-400" />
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
                                    <select
                                        value={paymentStatus}
                                        onChange={(e) => setPaymentStatus(e.target.value)}
                                        className="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm text-sm"
                                    >
                                        <option value="All">All Statuses</option>
                                        <option value="Full Payment">Full Payment</option>
                                        <option value="Part Payment">Part Payment</option>
                                        <option value="No Payment">No Payment</option>
                                    </select>
                                </div>
                                <PrimaryButton type="submit" className="flex items-center gap-2 h-9">
                                    <Filter className="h-4 w-4" /> Filter
                                </PrimaryButton>

                                <div className="flex items-center gap-2 relative ml-2 pl-4 border-l border-gray-200 dark:border-gray-700">
                                    <input
                                        type="text"
                                        list="doctors-list"
                                        placeholder="Search Doctor..."
                                        className="text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm h-9 w-48"
                                        onChange={(e) => {
                                            const docName = e.target.value;
                                            const doc = doctors.find(d => d.name === docName);
                                            if (doc) {
                                                const source = { source_type: 'Doctor', source_name: doc.name, total_amount: 0 };
                                                setSelectedSource(source);
                                                fetchSourcePatients(source);
                                                e.target.value = ''; // Reset so they can search another
                                            }
                                        }}
                                    />
                                    <datalist id="doctors-list">
                                        {doctors.map(doc => (
                                            <option key={doc.id} value={doc.name} />
                                        ))}
                                    </datalist>
                                </div>

                                <div className="flex items-center gap-2 relative ml-2 pl-4 border-l border-gray-200 dark:border-gray-700">
                                    <input
                                        type="text"
                                        list="hospitals-list"
                                        placeholder="Search Hospital..."
                                        className="text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm h-9 w-48"
                                        onChange={(e) => {
                                            const hospName = e.target.value;
                                            const hosp = hospitals.find(h => h.name === hospName);
                                            if (hosp) {
                                                const source = { source_type: 'Hospital', source_name: hosp.name, total_amount: 0 };
                                                setSelectedSource(source);
                                                fetchSourcePatients(source, true);
                                                e.target.value = ''; // Reset so they can search another
                                            }
                                        }}
                                    />
                                    <datalist id="hospitals-list">
                                        {hospitals.map(hosp => (
                                            <option key={hosp.id} value={hosp.name} />
                                        ))}
                                    </datalist>
                                </div>

                                {canViewSensitiveData && (
                                    <button
                                        type="button"
                                        onClick={() => setRevealStats(!revealStats)}
                                        className="p-2 text-gray-400 hover:text-indigo-600 transition-colors"
                                        title={revealStats ? "Hide Financials" : "Show Financials"}
                                    >
                                        {revealStats ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                                    </button>
                                )}
                            </form>

                            {canManageExpenses && (
                                <div className="flex items-center gap-2">
                                    <SecondaryButton onClick={openRenameModal} className="h-9 hidden md:flex items-center">
                                        <Edit className="h-4 w-4 mr-2 text-indigo-500" /> Rename Category
                                    </SecondaryButton>
                                    <PrimaryButton
                                        onClick={() => setIsAddingExpense(!isAddingExpense)}
                                        className="bg-indigo-600 hover:bg-indigo-700 flex items-center gap-2 h-9"
                                    >
                                        <Plus className="h-4 w-4" /> Record Expense
                                    </PrimaryButton>
                                </div>
                            )}
                        </div>

                        {/* Stats Cards */}
                        {canViewSensitiveData && (
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-6 mt-8">
                                <div className="bg-emerald-50 dark:bg-emerald-900/20 p-6 rounded-xl border border-emerald-100 dark:border-emerald-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-emerald-600 dark:text-emerald-400 text-sm font-bold uppercase tracking-wider">Total Amount Received</span>
                                        <ArrowUpCircle className="h-8 w-8 text-emerald-500" />
                                    </div>
                                    <div className="text-3xl font-black text-emerald-700 dark:text-emerald-300">
                                        {formatAmount(totalIncome)}
                                    </div>
                                </div>

                                <div className="bg-rose-50 dark:bg-rose-900/20 p-6 rounded-xl border border-rose-100 dark:border-rose-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-rose-600 dark:text-rose-400 text-sm font-bold uppercase tracking-wider">Total Expenses</span>
                                        <ArrowDownCircle className="h-8 w-8 text-rose-500" />
                                    </div>
                                    <div className="text-3xl font-black text-rose-700 dark:text-rose-300">
                                        {formatAmount(totalExpenses)}
                                    </div>
                                </div>

                                <div className="bg-amber-50 dark:bg-amber-900/20 p-6 rounded-xl border border-amber-100 dark:border-amber-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-amber-600 dark:text-amber-400 text-sm font-bold uppercase tracking-wider">Balance</span>
                                        <Wallet className="h-8 w-8 text-amber-500" />
                                    </div>
                                    <div className="text-3xl font-black text-amber-700 dark:text-amber-300">
                                        {formatAmount(totalBalance)}
                                    </div>
                                </div>

                                <div className="bg-blue-50 dark:bg-blue-900/20 p-6 rounded-xl border border-blue-100 dark:border-blue-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-blue-600 dark:text-blue-400 text-sm font-bold uppercase tracking-wider">Total Income Expected</span>
                                        <PieChart className="h-8 w-8 text-blue-500" />
                                    </div>
                                    <div className="text-3xl font-black text-blue-700 dark:text-blue-300">
                                        {formatAmount(totalBilled)}
                                    </div>
                                </div>

                                <div className="bg-purple-50 dark:bg-purple-900/20 p-6 rounded-xl border border-purple-100 dark:border-purple-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-purple-600 dark:text-purple-400 text-sm font-bold uppercase tracking-wider">Total Discounts Given</span>
                                        <Percent className="h-8 w-8 text-purple-500" />
                                    </div>
                                    <div className="text-3xl font-black text-purple-700 dark:text-purple-300">
                                        {formatAmount(totalDiscountGiven)}
                                    </div>
                                    <div className="text-xs text-purple-600 dark:text-purple-400 mt-1 font-semibold">
                                        Gross Billed: {formatAmount(grossBilled)}
                                    </div>
                                </div>

                                <div className="bg-indigo-50 dark:bg-indigo-900/20 p-6 rounded-xl border border-indigo-100 dark:border-indigo-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-indigo-600 dark:text-indigo-400 text-sm font-bold uppercase tracking-wider">Received for Period Orders</span>
                                        <CheckCircle className="h-8 w-8 text-indigo-500" />
                                    </div>
                                    <div className="text-3xl font-black text-indigo-700 dark:text-indigo-300">
                                        {formatAmount(periodPaid)}
                                    </div>
                                </div>

                                <div className="bg-orange-50 dark:bg-orange-900/20 p-6 rounded-xl border border-orange-100 dark:border-orange-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-orange-600 dark:text-orange-400 text-sm font-bold uppercase tracking-wider">Total Outstanding</span>
                                        <DollarSign className="h-8 w-8 text-orange-500" />
                                    </div>
                                    <div className="text-3xl font-black text-orange-700 dark:text-orange-300">
                                        {formatAmount(outstanding)}
                                    </div>
                                </div>

                                <div className="bg-cyan-50 dark:bg-cyan-900/20 p-6 rounded-xl border border-cyan-100 dark:border-cyan-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-cyan-600 dark:text-cyan-400 text-sm font-bold uppercase tracking-wider">Total Wallet Balances</span>
                                        <Wallet className="h-8 w-8 text-cyan-500" />
                                    </div>
                                    <div className="text-3xl font-black text-cyan-700 dark:text-cyan-300">
                                        {formatAmount(totalWalletBalances)}
                                    </div>
                                </div>

                                <div className="bg-fuchsia-50 dark:bg-fuchsia-900/20 p-6 rounded-xl border border-fuchsia-100 dark:border-fuchsia-800">
                                    <div className="flex items-center justify-between mb-2">
                                        <span className="text-fuchsia-600 dark:text-fuchsia-400 text-sm font-bold uppercase tracking-wider">Total Wallet Spending</span>
                                        <ArrowDownCircle className="h-8 w-8 text-fuchsia-500" />
                                    </div>
                                    <div className="text-3xl font-black text-fuchsia-700 dark:text-fuchsia-300">
                                        {formatAmount(totalWalletSpent)}
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Record Expense Form (Collapsible) */}
                    {isAddingExpense && (
                        <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6 border-2 border-indigo-500 animate-in fade-in slide-in-from-top-4 duration-300">
                            <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                                <Plus className="h-5 w-5 text-indigo-500" /> New Expense Entry
                            </h3>
                            <form onSubmit={submitExpense} className="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                                <div>
                                    <InputLabel htmlFor="amount" value="Amount ({currency})" />
                                    <TextInput
                                        id="amount"
                                        type="number"
                                        step="0.01"
                                        className="mt-1 block w-full"
                                        value={data.amount}
                                        onChange={(e) => setData('amount', e.target.value)}
                                        required
                                    />
                                    <InputError message={errors.amount} className="mt-2" />
                                </div>
                                <div>
                                    <div className="flex justify-between items-center mb-1">
                                        <InputLabel htmlFor="category" value="Category" />
                                        <button
                                            type="button"
                                            onClick={() => setIsAddingCategory(true)}
                                            className="text-[10px] font-bold text-indigo-600 hover:text-indigo-800 flex items-center"
                                        >
                                            <Plus className="h-2.5 w-2.5 mr-0.5" /> ADD NEW
                                        </button>
                                    </div>
                                    {isAddingCategory ? (
                                        <div className="flex gap-1 animate-in zoom-in-95 duration-200">
                                            <TextInput
                                                className="block w-full h-8 text-xs"
                                                value={newCategoryName}
                                                onChange={(e) => setNewCategoryName(e.target.value)}
                                                placeholder="Category Name"
                                                autoFocus
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault();
                                                        addCategory();
                                                    }
                                                    if (e.key === 'Escape') setIsAddingCategory(false);
                                                }}
                                            />
                                            <button
                                                type="button"
                                                onClick={addCategory}
                                                className="bg-indigo-600 text-white p-1 rounded hover:bg-indigo-700"
                                            >
                                                <Plus className="h-4 w-4" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setIsAddingCategory(false)}
                                                className="text-gray-400 p-1 hover:text-gray-600"
                                            >
                                                <EyeOff className="h-4 w-4" />
                                            </button>
                                        </div>
                                    ) : (
                                        <select
                                            id="category"
                                            className="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm h-11"
                                            value={data.category}
                                            onChange={(e) => setData('category', e.target.value)}
                                            required
                                        >
                                            {expenseCategories.map((cat: string) => <option key={cat} value={cat}>{cat}</option>)}
                                        </select>
                                    )}
                                    <InputError message={errors.category} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="entry_date" value="Date" />
                                    <TextInput
                                        id="entry_date"
                                        type="date"
                                        className="mt-1 block w-full"
                                        value={data.entry_date}
                                        onChange={(e) => setData('entry_date', e.target.value)}
                                        required
                                    />
                                    <InputError message={errors.entry_date} className="mt-2" />
                                </div>
                                <div className="md:col-span-3">
                                    <InputLabel htmlFor="description" value="Description" />
                                    <TextInput
                                        id="description"
                                        className="mt-1 block w-full"
                                        value={data.description}
                                        onChange={(e) => setData('description', e.target.value)}
                                        required
                                        placeholder="e.g. Purchase of chemistry reagents from vendor X"
                                    />
                                    <InputError message={errors.description} className="mt-2" />
                                </div>
                                <div className="flex gap-2">
                                    <PrimaryButton className="w-full justify-center" disabled={processing}>
                                        Save Entry
                                    </PrimaryButton>
                                    <button
                                        type="button"
                                        onClick={() => setIsAddingExpense(false)}
                                        className="px-4 py-2 text-gray-500 hover:text-gray-700"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        {/* Income Source Breakdown */}
                        <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                            <div className="p-6 border-b dark:border-gray-700 flex items-center justify-between">
                                <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                    <PieChart className="h-5 w-5 text-emerald-500" /> Income by Source
                                </h3>
                            </div>
                            <div className="p-6 overflow-x-auto">
                                <table className="w-full text-left">
                                    <thead>
                                        <tr className="text-xs font-bold text-gray-500 uppercase">
                                            <th className="pb-3 px-2">Source Type</th>
                                            <th className="pb-3 px-2">Account Name</th>
                                            <th className="pb-3 px-2 text-right">Total Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y dark:divide-gray-700">
                                        {(incomeSources?.data || []).length > 0 ? (incomeSources?.data || []).map((item, idx) => (
                                            <tr
                                                key={idx}
                                                className="text-sm hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer transition-colors"
                                                onClick={() => {
                                                    setSelectedSource(item);
                                                    fetchSourcePatients(item);
                                                }}
                                            >
                                                <td className="py-3 px-2 font-medium">
                                                    <span className={`px-2 py-0.5 rounded-full text-[10px] uppercase ${item.source_type === 'Walk-in' ? 'bg-blue-100 text-blue-700' :
                                                        item.source_type === 'HMO' ? 'bg-purple-100 text-purple-700' :
                                                            item.source_type === 'Hospital' ? 'bg-orange-100 text-orange-700' :
                                                                'bg-teal-100 text-teal-700'
                                                        }`}>
                                                        {item.source_type}
                                                    </span>
                                                </td>
                                                <td className="py-3 px-2 text-gray-600 dark:text-gray-400 font-bold">{item.source_name}</td>
                                                <td className="py-3 px-2 text-right font-bold text-gray-900 dark:text-gray-100">{currency}{Number(item.total_amount).toLocaleString()}</td>
                                            </tr>
                                        )) : (
                                            <tr>
                                                <td colSpan={3} className="py-8 text-center text-gray-400 italic">No income records found for this period.</td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <div className="p-4 border-t dark:border-gray-700">
                                <Pagination links={incomeSources?.links || []} />
                            </div>
                        </div>

                        {/* Source Details Modal */}
                        <Modal show={selectedSource !== null} onClose={() => setSelectedSource(null)} maxWidth="2xl">
                            <div className="p-6">
                                <div className="flex justify-between items-start mb-4">
                                    <div>
                                        <h2 className="text-xl font-bold dark:text-gray-100">
                                            {selectedSource?.source_name}
                                        </h2>
                                        <p className="text-sm text-gray-500">{selectedSource?.source_type} Invoice</p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                                        {!isDesktopApp && (
                                            <button
                                                type="button"
                                                onClick={handleWhatsAppShare}
                                                disabled={sharingSource}
                                                className="flex items-center gap-1 text-green-600 hover:text-green-700 border border-green-200 px-3 py-1.5 rounded text-sm font-bold bg-green-50 dark:bg-green-900/20 dark:border-green-900/50 disabled:opacity-60"
                                            >
                                                <svg className="h-4 w-4 fill-current" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" /></svg>
                                                {sharingSource ? 'Preparing…' : 'WhatsApp'}
                                            </button>
                                        )}
                                        <a
                                            href={route('accounting.export-pdf') + `?${sourceShareParams().toString()}`}
                                            className="flex items-center gap-1 text-rose-600 hover:text-rose-700 border border-rose-200 px-3 py-1.5 rounded text-sm font-bold bg-rose-50 dark:bg-rose-900/20 dark:border-rose-900/50"
                                        >
                                            <svg className="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                            PDF
                                        </a>
                                        <button
                                            type="button"
                                            onClick={printSourceLedger}
                                            className="flex items-center gap-1 text-indigo-600 hover:text-indigo-700 border border-indigo-200 px-3 py-1.5 rounded text-sm font-bold bg-indigo-50 dark:bg-indigo-900/20 dark:border-indigo-900/50"
                                        >
                                            <Printer className="h-4 w-4" /> Print
                                        </button>
                                        <SecondaryButton onClick={() => setSelectedSource(null)}>Close</SecondaryButton>
                                    </div>
                                </div>

                                <div className="flex justify-between items-center bg-gray-100 dark:bg-gray-700/50 p-2 mb-4 rounded border dark:border-gray-600 print:hidden">
                                    <div className="flex items-center gap-2 w-full flex-wrap">
                                        <TextInput
                                            type="number"
                                            value={partPaymentAmount}
                                            onChange={(e) => setPartPaymentAmount(e.target.value)}
                                            placeholder="Part Payment Amount..."
                                            className="h-9 flex-1 min-w-[150px] text-sm dark:bg-gray-800"
                                        />
                                        <select
                                            value={paymentMethod}
                                            onChange={(e) => setPaymentMethod(e.target.value)}
                                            className="h-9 rounded border-gray-300 dark:border-gray-600 dark:bg-gray-800 text-sm min-w-[100px]"
                                        >
                                            <option value="Cash">Cash</option>
                                            <option value="Transfer">Transfer</option>
                                            <option value="POS">POS</option>
                                        </select>
                                        <PrimaryButton onClick={() => handleBatchPay(false)} className="h-9 py-0 px-4 text-sm font-bold">PAY</PrimaryButton>
                                        <span className="text-gray-400 font-black">|</span>
                                        <button
                                            type="button"
                                            onClick={() => handleBatchPay(true)}
                                            className="h-9 px-4 rounded font-bold text-sm uppercase bg-green-500 text-white hover:bg-green-600 transition-colors whitespace-nowrap"
                                        >
                                            PAY ALL
                                        </button>
                                        
                                        <span className="text-gray-400 font-black ml-2 mr-2 border-l border-gray-300 dark:border-gray-500 h-6"></span>
                                        
                                        <div className="flex items-center gap-2">
                                            <TextInput
                                                type="number"
                                                value={discountPercentage}
                                                onChange={(e) => setDiscountPercentage(e.target.value)}
                                                placeholder="% Discount"
                                                className="h-9 w-28 text-sm dark:bg-gray-800"
                                                min="0"
                                                max="100"
                                            />
                                            <SecondaryButton type="button" onClick={handleApplyDiscount} className="h-9 py-0 px-4 text-sm font-bold whitespace-nowrap bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border-indigo-200 dark:bg-indigo-900/30 dark:hover:bg-indigo-900/50 dark:text-indigo-300 dark:border-indigo-800">
                                                Apply
                                            </SecondaryButton>
                                        </div>
                                    </div>
                                </div>

                                <div id="print-area" className="max-h-[60vh] overflow-x-auto overflow-y-auto border rounded-lg dark:border-gray-700 print:max-h-none print:overflow-visible">
                                    <table className="w-full text-left text-sm">
                                        <thead className="bg-gray-50 dark:bg-gray-900/50">
                                            <tr className="text-[10px] font-bold text-gray-500 uppercase">
                                                <th className="p-3">Date</th>
                                                <th className="p-3">Lab No</th>
                                                <th className="p-3">Name</th>
                                                <th className="p-3">Investigations</th>
                                                <th className="p-3 text-right">Gross</th>
                                                <th className="p-3 text-right">Discount</th>
                                                <th className="p-3 text-right">Net Billed</th>
                                                <th className="p-3 text-right print:hidden text-indigo-600 bg-indigo-50/50 dark:bg-indigo-900/20">Paid in Period</th>
                                                <th className="p-3 text-right print:hidden">Balance</th>
                                                <th className="p-3 text-center print:hidden">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y dark:divide-gray-700">
                                            {loadingPatients ? (
                                                <tr><td colSpan={10} className="p-8 text-center border-0">Loading...</td></tr>
                                            ) : (sourcePatients || []).length === 0 ? (
                                                <tr><td colSpan={10} className="p-8 text-center italic text-gray-500 border-0">No records found.</td></tr>
                                            ) : (sourcePatients || []).map((p: any) => {
                                                const gross = Number(p.price || 0);
                                                const disc = Number(p.discount || 0);
                                                const net = Math.max(0, gross - disc);
                                                const paidInPeriod = Number(p.period_payments || 0);
                                                const totalPaid = Number(p.amount_paid || 0);
                                                const balance = Math.max(0, net - totalPaid);
                                                return (
                                                <Fragment key={p.id}>
                                                    <tr 
                                                        className={`hover:bg-gray-50 dark:hover:bg-gray-800/50 ${balance > 0 ? 'cursor-pointer hover:bg-indigo-50/50 dark:hover:bg-indigo-900/30' : ''}`}
                                                        onClick={() => {
                                                            if (balance > 0) {
                                                                if (editingPaymentId === p.id) {
                                                                    setEditingPaymentId(null);
                                                                } else {
                                                                    setEditingPaymentId(p.id);
                                                                    setIndividualPaymentAmount(balance.toString());
                                                                }
                                                            }
                                                        }}
                                                        title={balance > 0 ? "Click to add individual payment" : ""}
                                                    >
                                                        <td className="p-3 text-[11px] whitespace-nowrap">{formatDate(p.ordered_at)}</td>
                                                        <td className="p-3 font-mono text-[11px] font-bold">{p.order_number}</td>
                                                        <td className="p-3 font-medium dark:text-gray-200">
                                                            {p.patient?.first_name} {p.patient?.last_name}
                                                        </td>
                                                        <td className="p-3 text-[11px] max-w-[200px]">
                                                            {p.test?.test_name || 'N/A'}
                                                        </td>
                                                        <td className="p-3 text-right text-gray-500">{currency}{gross.toLocaleString()}</td>
                                                        <td className="p-3 text-right font-medium text-emerald-600">{disc > 0 ? `-${currency}${disc.toLocaleString()}` : '-'}</td>
                                                        <td className="p-3 text-right font-bold text-gray-900 dark:text-gray-100">{currency}{net.toLocaleString()}</td>
                                                        <td className="p-3 text-right text-indigo-700 font-black bg-indigo-50/30 dark:bg-indigo-900/10 print:hidden">{currency}{paidInPeriod.toLocaleString()}</td>
                                                        <td className={`p-3 text-right font-bold print:hidden ${balance > 0 ? 'text-red-500' : 'text-emerald-600'}`}>{currency}{balance.toLocaleString()}</td>
                                                        <td className="p-3 text-center print:hidden">
                                                            <span className={`px-1.5 py-0.5 rounded text-[9px] font-black uppercase ${p.payment_status === 'paid' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'}`}>
                                                                {p.payment_status}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                    {editingPaymentId === p.id && (
                                                        <tr className="bg-indigo-50/50 dark:bg-indigo-900/30 print:hidden border-b-2 border-indigo-200 dark:border-indigo-800">
                                                            <td colSpan={10} className="p-3">
                                                                <div className="flex items-center justify-end gap-3 w-full">
                                                                    <span className="text-xs font-bold text-indigo-800 dark:text-indigo-200">
                                                                        Pay for {p.patient?.first_name} {p.patient?.last_name}:
                                                                    </span>
                                                                    <TextInput
                                                                        type="number"
                                                                        value={individualPaymentAmount}
                                                                        onChange={(e) => setIndividualPaymentAmount(e.target.value)}
                                                                        className="h-8 w-32 text-xs dark:bg-gray-800"
                                                                        autoFocus
                                                                    />
                                                                    <select
                                                                        value={paymentMethod}
                                                                        onChange={(e) => setPaymentMethod(e.target.value)}
                                                                        className="h-8 text-xs border-gray-300 rounded dark:bg-gray-800 dark:border-gray-600 dark:text-gray-200"
                                                                    >
                                                                        <option value="Cash">Cash</option>
                                                                        <option value="Transfer">Transfer</option>
                                                                        <option value="POS">POS</option>
                                                                    </select>
                                                                    <PrimaryButton
                                                                        onClick={() => handleIndividualPayment(p)}
                                                                        className="h-8 py-0 px-4 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 focus:bg-indigo-700 active:bg-indigo-900"
                                                                    >
                                                                        Save
                                                                    </PrimaryButton>
                                                                    <SecondaryButton
                                                                        onClick={() => setEditingPaymentId(null)}
                                                                        className="h-8 px-4 text-xs"
                                                                    >
                                                                        Cancel
                                                                    </SecondaryButton>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    )}
                                                </Fragment>
                                                );
                                            })}
                                        </tbody>
                                        <tfoot className="bg-gray-100 dark:bg-gray-900/80 font-bold">
                                            <tr>
                                                <td colSpan={4} className="p-3 text-right uppercase text-xs tracking-wider">Totals:</td>
                                                <td className="p-3 text-right text-sm border-t-2 border-double border-gray-400">
                                                    {currency}{(sourcePatients || []).reduce((acc, curr) => acc + Number(curr.price || 0), 0).toLocaleString()}
                                                </td>
                                                <td className="p-3 text-right text-sm text-emerald-600 border-t-2 border-double border-gray-400">
                                                    -{currency}{(sourcePatients || []).reduce((acc, curr) => acc + Number(curr.discount || 0), 0).toLocaleString()}
                                                </td>
                                                <td className="p-3 text-right text-base border-t-2 border-double border-gray-400">
                                                    {currency}{(sourcePatients || []).reduce((acc, curr) => acc + (Number(curr.price || 0) - Number(curr.discount || 0)), 0).toLocaleString()}
                                                </td>
                                                <td colSpan={3} className="print:hidden"></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <div className="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div className="p-4 bg-gray-50 dark:bg-gray-900 rounded-lg flex justify-between items-center border dark:border-gray-700">
                                        <span className="text-sm font-bold text-gray-500 uppercase">Total Gross:</span>
                                        <span className="text-lg font-black text-gray-800 dark:text-gray-100">
                                            {currency}{(sourcePatients || []).reduce((acc, curr) => acc + Number(curr.price || 0), 0).toLocaleString()}
                                        </span>
                                    </div>
                                    <div className="p-4 bg-emerald-50 dark:bg-emerald-900/20 rounded-lg flex justify-between items-center border border-emerald-100 dark:border-emerald-800">
                                        <span className="text-sm font-bold text-emerald-700 dark:text-emerald-400 uppercase">Total Discount:</span>
                                        <span className="text-lg font-black text-emerald-600 dark:text-emerald-400">
                                            -{currency}{(sourcePatients || []).reduce((acc, curr) => acc + Number(curr.discount || 0), 0).toLocaleString()}
                                        </span>
                                    </div>
                                </div>
                                <div className="mt-2 p-4 bg-gray-50 dark:bg-gray-900 rounded-lg flex justify-between items-center border dark:border-gray-700">
                                    <div className="flex flex-col">
                                        <span className="text-sm font-bold text-gray-500 uppercase">Total Outstanding Balance:</span>
                                        <span className="text-xs text-gray-400">(Amount yet to be paid)</span>
                                    </div>
                                    <span className="text-2xl font-black text-red-500">{currency}{sourcePatients.reduce((acc, curr) => {
                                        const net = Math.max(0, Number(curr.price || 0) - Number(curr.discount || 0));
                                        return acc + Math.max(0, net - Number(curr.amount_paid || 0));
                                    }, 0).toLocaleString()}
                                    </span>
                                </div>

                                <div className="mt-2 p-4 bg-indigo-50 dark:bg-indigo-900/20 rounded-lg flex justify-between items-center border border-indigo-100 dark:border-indigo-800">
                                    <span className="text-sm font-bold text-indigo-600 dark:text-indigo-400 uppercase">Period Total for Source (Received):</span>
                                    <span className="text-xl font-black text-indigo-600 dark:text-indigo-400">{currency}{sourcePatients.reduce((acc, curr) => acc + Number(curr.period_payments || 0), 0).toLocaleString()}
                                    </span>
                                </div>
                            </div>
                        </Modal>

                        {/* Recent Expenses List */}
                        <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                            <div className="p-6 border-b dark:border-gray-700 flex flex-col gap-4">
                                <div className="flex items-center justify-between">
                                    <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                        <ArrowDownCircle className="h-5 w-5 text-rose-500" /> Expense Records
                                    </h3>
                                </div>
                                <form onSubmit={handleFilter} className="flex flex-wrap items-center gap-2">
                                    <div className="relative flex-1 min-w-[150px]">
                                        <TextInput
                                            className="w-full text-xs h-9"
                                            placeholder="Search category, description..."
                                            value={expenseSearch}
                                            onChange={(e) => setExpenseSearch(e.target.value)}
                                        />
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <TextInput
                                            type="date"
                                            value={expenseStartDate}
                                            onChange={(e) => setExpenseStartDate(e.target.value)}
                                            className="text-xs h-9"
                                        />
                                        <span className="text-gray-400 text-xs">to</span>
                                        <TextInput
                                            type="date"
                                            value={expenseEndDate}
                                            onChange={(e) => setExpenseEndDate(e.target.value)}
                                            className="text-xs h-9"
                                        />
                                    </div>
                                    <PrimaryButton type="submit" className="h-9 py-0 px-3 text-xs">
                                        Filter
                                    </PrimaryButton>
                                </form>
                            </div>
                            
                            {expensesByCategory && expensesByCategory.length > 0 && (
                                <div className="px-6 pb-2">
                                    <div className="flex flex-wrap gap-2">
                                        {expensesByCategory.map((cat, idx) => (
                                            <div key={idx} className="bg-rose-50 dark:bg-rose-900/20 border border-rose-100 dark:border-rose-800 rounded-lg px-3 py-1.5 flex flex-col">
                                                <span className="text-[10px] font-bold text-rose-500 uppercase">{cat.category}</span>
                                                <span className="text-sm font-black text-rose-700 dark:text-rose-300">{formatAmount(Number(cat.total_amount))}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <div className="p-6 overflow-x-auto">
                                <table className="w-full text-left">
                                    <thead>
                                        <tr className="text-xs font-bold text-gray-500 uppercase">
                                            <th className="pb-3 px-2">Date</th>
                                            <th className="pb-3 px-2">Category / Desc</th>
                                            <th className="pb-3 px-2 text-right">Amount</th>
                                            <th className="pb-3 px-2"></th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y dark:divide-gray-700">
                                        {(expenses?.data || []).length > 0 ? (expenses?.data || []).map((expense) => (
                                            <tr key={expense.id} className="text-sm hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                                <td className="py-3 px-2 text-gray-500 whitespace-nowrap">
                                                    {formatDate(expense.entry_date)}
                                                </td>
                                                <td className="py-3 px-2">
                                                    <div className="font-bold text-gray-800 dark:text-gray-200">{expense.category}</div>
                                                    <div className="text-xs text-gray-400 truncate max-w-[150px]">{expense.description}</div>
                                                </td>
                                                <td className="py-3 px-2 text-right font-bold text-rose-600">{currency}{Number(expense.amount).toLocaleString()}
                                                </td>
                                                <td className="py-3 px-2 text-right">
                                                    {canManageExpenses && (
                                                        <>
                                                            <button
                                                                onClick={() => openEditModal(expense)}
                                                                className="text-gray-400 hover:text-indigo-600 transition-colors mr-3"
                                                                title="Edit Expense"
                                                            >
                                                                <Edit className="h-4 w-4" />
                                                            </button>
                                                            <button
                                                                onClick={() => deleteExpense(expense.id)}
                                                                className="text-gray-400 hover:text-rose-600 transition-colors"
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </button>
                                                        </>
                                                    )}
                                                </td>
                                            </tr>
                                        )) : (
                                            <tr>
                                                <td colSpan={4} className="py-8 text-center text-gray-400 italic">No expenses recorded for this period.</td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <div className="p-4 border-t dark:border-gray-700">
                                <Pagination links={expenses?.links || []} />
                            </div>
                        </div>
                    </div>

                    {/* Outstanding Payments List */}
                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                        <div className="p-6 border-b dark:border-gray-700 flex items-center justify-between">
                            <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                <DollarSign className="h-5 w-5 text-orange-500" /> Outstanding Payments
                            </h3>
                        </div>
                        <div className="p-6 overflow-x-auto">
                            <table className="w-full text-left">
                                <thead>
                                    <tr className="text-xs font-bold text-gray-500 uppercase">
                                        <th className="pb-3 px-2">Date / Order #</th>
                                        <th className="pb-3 px-2">Patient</th>
                                        <th className="pb-3 px-2">Investigation</th>
                                        <th className="pb-3 px-2 text-right">Billed</th>
                                        <th className="pb-3 px-2 text-right">Paid</th>
                                        <th className="pb-3 px-2 text-right">Balance</th>
                                        <th className="pb-3 px-2"></th>
                                    </tr>
                                </thead>
                                    <tbody className="divide-y dark:divide-gray-700">
                                    {(outstandingOrders?.data || []).length > 0 ? (outstandingOrders?.data || []).map((order) => {
                                        const gross = Number(order.total_price || 0);
                                        const disc = Number(order.total_discount || 0);
                                        const net = Math.max(0, gross - disc);
                                        const paid = Number(order.total_paid || 0);
                                        const balance = Number(order.balance ?? Math.max(0, net - paid));
                                        return (
                                            <tr key={order.order_number} className="text-sm hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                                <td className="py-3 px-2">
                                                    <div className="text-gray-500 whitespace-nowrap">{formatDate(order.ordered_at)}</div>
                                                    <div className="font-mono text-xs font-bold">{order.order_number}</div>
                                                </td>
                                                <td className="py-3 px-2">
                                                    <div className="font-bold text-gray-800 dark:text-gray-200">
                                                        {order.patient?.first_name} {order.patient?.last_name}
                                                    </div>
                                                </td>
                                                <td className="py-3 px-2 max-w-[200px] truncate text-gray-600 dark:text-gray-400">
                                                    {order.tests && order.tests.length > 0 
                                                        ? order.tests.map((t: any) => t.test_name).join(', ') 
                                                        : 'N/A'}
                                                </td>
                                                <td className="py-3 px-2 text-right font-medium">
                                                    <div className="font-bold text-gray-900 dark:text-gray-100">
                                                        {currency}{net.toLocaleString()}
                                                    </div>
                                                    {disc > 0 && (
                                                        <div className="text-[10px] text-gray-400">
                                                            <span className="line-through">{currency}{gross.toLocaleString()}</span>
                                                            <span className="text-emerald-600 font-bold ml-1">(-{currency}{disc.toLocaleString()})</span>
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="py-3 px-2 text-right font-medium text-emerald-600">
                                                    {currency}{paid.toLocaleString()}
                                                </td>
                                                <td className="py-3 px-2 text-right font-black text-rose-600">
                                                    {currency}{balance.toLocaleString()}
                                                </td>
                                                <td className="py-3 px-2 text-right">
                                                    <Link 
                                                        href={route('test-orders.show-batch', order.order_number)}
                                                        className="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 font-medium text-xs"
                                                    >
                                                        View Order
                                                    </Link>
                                                </td>
                                            </tr>
                                        );
                                    }) : (
                                        <tr>
                                            <td colSpan={7} className="py-8 text-center text-gray-400 italic">No outstanding payments found.</td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <div className="p-4 border-t dark:border-gray-700">
                            <Pagination links={outstandingOrders?.links || []} />
                        </div>
                    </div>

                </div>
            </div>
            <Modal show={editingExpenseId !== null} onClose={() => { setEditingExpenseId(null); reset(); }}>
                <div className="p-6">
                    <h2 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                        <Edit className="h-5 w-5 text-indigo-500" /> Edit Expense Record
                    </h2>
                    <form onSubmit={submitUpdateExpense} className="space-y-4">
                        <div>
                            <InputLabel htmlFor="edit_amount" value={`Amount (${currency})`} />
                            <TextInput
                                id="edit_amount"
                                type="number"
                                step="0.01"
                                className="mt-1 block w-full"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                                required
                            />
                            <InputError message={errors.amount} className="mt-2" />
                        </div>
                        <div>
                            <div className="flex justify-between items-center mb-1">
                                <InputLabel htmlFor="edit_category" value="Category" />
                                <button
                                    type="button"
                                    onClick={() => setIsAddingCategory(true)}
                                    className="text-[10px] font-bold text-indigo-600 hover:text-indigo-800 flex items-center"
                                >
                                    <Plus className="h-2.5 w-2.5 mr-0.5" /> ADD NEW
                                </button>
                            </div>
                            {isAddingCategory ? (
                                <div className="flex gap-1 animate-in zoom-in-95 duration-200">
                                    <TextInput
                                        className="block w-full h-11 text-sm"
                                        value={newCategoryName}
                                        onChange={(e) => setNewCategoryName(e.target.value)}
                                        placeholder="Category Name"
                                        autoFocus
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                addCategory();
                                            }
                                            if (e.key === 'Escape') setIsAddingCategory(false);
                                        }}
                                    />
                                    <button
                                        type="button"
                                        onClick={addCategory}
                                        className="bg-indigo-600 text-white px-3 rounded hover:bg-indigo-700"
                                    >
                                        <Plus className="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setIsAddingCategory(false)}
                                        className="text-gray-400 px-2 hover:text-gray-600"
                                    >
                                        <EyeOff className="h-4 w-4" />
                                    </button>
                                </div>
                            ) : (
                                <select
                                    id="edit_category"
                                    className="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm h-11 mt-1"
                                    value={data.category}
                                    onChange={(e) => setData('category', e.target.value)}
                                    required
                                >
                                    {expenseCategories.map((cat: string) => <option key={cat} value={cat}>{cat}</option>)}
                                </select>
                            )}
                            <InputError message={errors.category} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="edit_entry_date" value="Date" />
                            <TextInput
                                id="edit_entry_date"
                                type="date"
                                className="mt-1 block w-full"
                                value={data.entry_date}
                                onChange={(e) => setData('entry_date', e.target.value)}
                                required
                            />
                            <InputError message={errors.entry_date} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="edit_description" value="Description" />
                            <TextInput
                                id="edit_description"
                                className="mt-1 block w-full"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                required
                            />
                            <InputError message={errors.description} className="mt-2" />
                        </div>
                        <div className="flex gap-2 justify-end mt-6">
                            <SecondaryButton type="button" onClick={() => { setEditingExpenseId(null); reset(); }}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={processing}>
                                Save Changes
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>

            {/* Rename Category Modal */}
            <Modal show={isRenamingCategoryModalOpen} onClose={() => { setIsRenamingCategoryModalOpen(false); resetRename(); }}>
                <div className="p-6">
                    <h2 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                        <Edit className="h-5 w-5 text-indigo-500" /> Rename Expense Category
                    </h2>
                    <form onSubmit={submitRenameCategory} className="space-y-4">
                        <div>
                            <InputLabel htmlFor="old_category" value="Select Category to Rename" />
                            <select
                                id="old_category"
                                className="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm h-11 mt-1"
                                value={renameData.old_category}
                                onChange={(e) => setRenameData('old_category', e.target.value)}
                                required
                            >
                                {expenseCategories.map((cat: string) => <option key={cat} value={cat}>{cat}</option>)}
                            </select>
                            <InputError message={renameErrors.old_category} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="new_category" value="New Category Name" />
                            <TextInput
                                id="new_category"
                                className="mt-1 block w-full h-11"
                                value={renameData.new_category}
                                onChange={(e) => setRenameData('new_category', e.target.value)}
                                placeholder="Enter new name..."
                                required
                            />
                            <InputError message={renameErrors.new_category} className="mt-2" />
                        </div>
                        <div className="flex gap-2 justify-end mt-6">
                            <SecondaryButton type="button" onClick={() => { setIsRenamingCategoryModalOpen(false); resetRename(); }}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={renaming}>
                                Save Rename
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
