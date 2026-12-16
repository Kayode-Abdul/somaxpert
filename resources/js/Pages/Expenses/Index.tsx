import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, Link } from '@inertiajs/react';
import { PageProps } from '@/types';
import { hasPermission } from '@/Utils/permissions';
import {
    ArrowDownCircle,
    Calendar,
    Edit,
    EyeOff,
    Filter,
    Plus,
    Trash2,
} from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import { formatDate } from '@/Utils/dateUtils';

interface Expense {
    id: number;
    amount: number | string;
    category: string;
    description: string;
    entry_date: string;
    creator?: { first_name?: string; last_name?: string } | null;
}

export default function Index({
    auth,
    expenses = { data: [], links: [] },
    expensesByCategory = [],
    expenseCategories: expenseCategoriesProps = [],
    totalExpenses = 0,
    filters,
}: PageProps<{
    expenses: { data: Expense[]; links: any[] };
    expensesByCategory: { category: string; total_amount: number | string }[];
    expenseCategories: string[];
    totalExpenses: number;
    filters: { search?: string; start_date: string; end_date: string };
}>) {
    const currency = auth?.user?.lab?.currency || '₦';
    const [search, setSearch] = useState(filters?.search || '');
    const [startDate, setStartDate] = useState(filters?.start_date || '');
    const [endDate, setEndDate] = useState(filters?.end_date || '');
    const [isAddingExpense, setIsAddingExpense] = useState(false);
    const [editingExpenseId, setEditingExpenseId] = useState<number | null>(null);
    const [expenseCategories, setExpenseCategories] = useState<string[]>(
        expenseCategoriesProps.length
            ? expenseCategoriesProps
            : ['Reagents', 'Utilities', 'Salaries', 'Maintenance', 'Transport', 'Others'],
    );
    const [isAddingCategory, setIsAddingCategory] = useState(false);
    const [newCategoryName, setNewCategoryName] = useState('');
    const [isRenamingCategoryModalOpen, setIsRenamingCategoryModalOpen] = useState(false);

    useEffect(() => {
        if (expenseCategoriesProps?.length) {
            setExpenseCategories(expenseCategoriesProps);
        }
    }, [expenseCategoriesProps]);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        amount: '',
        category: expenseCategories[0] || 'Reagents',
        description: '',
        entry_date: new Date().toISOString().slice(0, 10),
    });

    const { data: renameData, setData: setRenameData, post: postRename, processing: renaming, errors: renameErrors, reset: resetRename } = useForm({
        old_category: '',
        new_category: '',
    });

    const formatAmount = (amount: number | string) =>
        `${currency}${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    const handleFilter: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(route('expenses.index'), {
            search,
            start_date: startDate,
            end_date: endDate,
        }, { preserveState: true });
    };

    const submitExpense: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('expenses.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setIsAddingExpense(false);
                reset();
                setData('category', expenseCategories[0] || 'Reagents');
                setData('entry_date', new Date().toISOString().slice(0, 10));
            },
        });
    };

    const submitUpdateExpense: FormEventHandler = (e) => {
        e.preventDefault();
        if (!editingExpenseId) return;
        put(route('expenses.update', editingExpenseId), {
            preserveScroll: true,
            onSuccess: () => {
                setEditingExpenseId(null);
                reset();
            },
        });
    };

    const openEditModal = (expense: Expense) => {
        clearErrors();
        setData({
            amount: String(expense.amount),
            category: expense.category,
            description: expense.description,
            entry_date: String(expense.entry_date).slice(0, 10),
        });
        setEditingExpenseId(expense.id);
    };

    const deleteExpense = (id: number) => {
        if (confirm('Delete this expense record?')) {
            router.delete(route('expenses.destroy', id), { preserveScroll: true });
        }
    };

    const addCategory = () => {
        const name = newCategoryName.trim();
        if (!name) return;
        if (!expenseCategories.includes(name)) {
            setExpenseCategories([...expenseCategories, name]);
        }
        setData('category', name);
        setNewCategoryName('');
        setIsAddingCategory(false);
    };

    const openRenameModal = () => {
        setRenameData({ old_category: expenseCategories[0] || '', new_category: '' });
        setIsRenamingCategoryModalOpen(true);
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Lab Expenses</h2>}
        >
            <Head title="Expenses" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6">
                        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                            <form onSubmit={handleFilter} className="flex flex-wrap items-center gap-3">
                                <div className="relative min-w-[180px]">
                                    <TextInput
                                        className="w-full text-sm h-9"
                                        placeholder="Search category, description..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                    />
                                </div>
                                <div className="flex items-center gap-2">
                                    <Calendar className="h-4 w-4 text-gray-400" />
                                    <TextInput type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)} className="text-sm h-9" />
                                    <span className="text-gray-500 text-sm">to</span>
                                    <TextInput type="date" value={endDate} onChange={(e) => setEndDate(e.target.value)} className="text-sm h-9" />
                                </div>
                                <PrimaryButton type="submit" className="flex items-center gap-2 h-9">
                                    <Filter className="h-4 w-4" /> Filter
                                </PrimaryButton>
                            </form>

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
                        </div>

                        <div className="mt-6 bg-rose-50 dark:bg-rose-900/20 p-5 rounded-xl border border-rose-100 dark:border-rose-800 max-w-sm">
                            <div className="flex items-center justify-between mb-1">
                                <span className="text-rose-600 dark:text-rose-400 text-xs font-bold uppercase tracking-wider">Period Total</span>
                                <ArrowDownCircle className="h-6 w-6 text-rose-500" />
                            </div>
                            <div className="text-2xl font-black text-rose-700 dark:text-rose-300">
                                {formatAmount(totalExpenses)}
                            </div>
                        </div>
                    </div>

                    {isAddingExpense && (
                        <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6 border-2 border-indigo-500">
                            <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                                <Plus className="h-5 w-5 text-indigo-500" /> New Expense Entry
                            </h3>
                            <form onSubmit={submitExpense} className="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                                <div>
                                    <InputLabel htmlFor="amount" value={`Amount (${currency})`} />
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
                                        <div className="flex gap-1">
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
                                            <button type="button" onClick={addCategory} className="bg-indigo-600 text-white p-1 rounded hover:bg-indigo-700">
                                                <Plus className="h-4 w-4" />
                                            </button>
                                            <button type="button" onClick={() => setIsAddingCategory(false)} className="text-gray-400 p-1 hover:text-gray-600">
                                                <EyeOff className="h-4 w-4" />
                                            </button>
                                        </div>
                                    ) : (
                                        <select
                                            id="category"
                                            className="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm h-11"
                                            value={data.category}
                                            onChange={(e) => setData('category', e.target.value)}
                                            required
                                        >
                                            {expenseCategories.map((cat) => (
                                                <option key={cat} value={cat}>{cat}</option>
                                            ))}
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
                                    <button type="button" onClick={() => setIsAddingExpense(false)} className="px-4 py-2 text-gray-500 hover:text-gray-700">
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                        <div className="p-6 border-b dark:border-gray-700 flex items-center justify-between">
                            <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                <ArrowDownCircle className="h-5 w-5 text-rose-500" /> Expense Records
                            </h3>
                            {hasPermission(auth.user, 'accounting.view') && (
                                <Link href={route('accounting.index')} className="text-xs font-semibold text-indigo-600 hover:underline">
                                    Open Accounting
                                </Link>
                            )}
                        </div>

                        {expensesByCategory.length > 0 && (
                            <div className="px-6 pt-4">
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
                                        <th className="pb-3 px-2">Recorded By</th>
                                        <th className="pb-3 px-2 text-right">Amount</th>
                                        <th className="pb-3 px-2"></th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y dark:divide-gray-700">
                                    {(expenses?.data || []).length > 0 ? (expenses.data || []).map((expense) => (
                                        <tr key={expense.id} className="text-sm hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                            <td className="py-3 px-2 text-gray-500 whitespace-nowrap">
                                                {formatDate(expense.entry_date)}
                                            </td>
                                            <td className="py-3 px-2">
                                                <div className="font-bold text-gray-800 dark:text-gray-200">{expense.category}</div>
                                                <div className="text-xs text-gray-400 truncate max-w-[220px]">{expense.description}</div>
                                            </td>
                                            <td className="py-3 px-2 text-xs text-gray-500">
                                                {expense.creator
                                                    ? `${expense.creator.first_name || ''} ${expense.creator.last_name || ''}`.trim() || '—'
                                                    : '—'}
                                            </td>
                                            <td className="py-3 px-2 text-right font-bold text-rose-600">
                                                {formatAmount(expense.amount)}
                                            </td>
                                            <td className="py-3 px-2 text-right whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() => openEditModal(expense)}
                                                    className="text-gray-400 hover:text-indigo-600 transition-colors mr-3"
                                                    title="Edit Expense"
                                                >
                                                    <Edit className="h-4 w-4" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => deleteExpense(expense.id)}
                                                    className="text-gray-400 hover:text-rose-600 transition-colors"
                                                    title="Delete Expense"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </td>
                                        </tr>
                                    )) : (
                                        <tr>
                                            <td colSpan={5} className="py-8 text-center text-gray-400 italic">
                                                No expenses recorded for this period.
                                            </td>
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
                            <InputLabel htmlFor="edit_category" value="Category" />
                            <select
                                id="edit_category"
                                className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                value={data.category}
                                onChange={(e) => setData('category', e.target.value)}
                                required
                            >
                                {expenseCategories.map((cat) => (
                                    <option key={cat} value={cat}>{cat}</option>
                                ))}
                            </select>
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
                        <div className="flex justify-end gap-2 pt-2">
                            <SecondaryButton type="button" onClick={() => { setEditingExpenseId(null); reset(); }}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={processing}>Save Changes</PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>

            <Modal show={isRenamingCategoryModalOpen} onClose={() => { setIsRenamingCategoryModalOpen(false); resetRename(); }}>
                <div className="p-6">
                    <h2 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-6">Rename Expense Category</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            postRename(route('expenses.rename-category'), {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setIsRenamingCategoryModalOpen(false);
                                    resetRename();
                                },
                            });
                        }}
                        className="space-y-4"
                    >
                        <div>
                            <InputLabel htmlFor="old_category" value="Current Category" />
                            <select
                                id="old_category"
                                className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm"
                                value={renameData.old_category}
                                onChange={(e) => setRenameData('old_category', e.target.value)}
                                required
                            >
                                {expenseCategories.map((cat) => (
                                    <option key={cat} value={cat}>{cat}</option>
                                ))}
                            </select>
                            <InputError message={renameErrors.old_category} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="new_category" value="New Name" />
                            <TextInput
                                id="new_category"
                                className="mt-1 block w-full"
                                value={renameData.new_category}
                                onChange={(e) => setRenameData('new_category', e.target.value)}
                                required
                            />
                            <InputError message={renameErrors.new_category} className="mt-2" />
                        </div>
                        <div className="flex justify-end gap-2 pt-2">
                            <SecondaryButton type="button" onClick={() => { setIsRenamingCategoryModalOpen(false); resetRename(); }}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton disabled={renaming}>Rename</PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
