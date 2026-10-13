import { useState, useEffect } from 'react';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { useForm, router } from '@inertiajs/react';
import { 
    DollarSign, ArrowUpCircle, FileText, TrendingUp, 
    X, CreditCard, Percent, ChevronRight, User, Calendar
} from 'lucide-react';
import axios from 'axios';
import { formatDate } from '@/Utils/dateUtils';

interface Props {
    show: boolean;
    onClose: () => void;
    entityId: number | null;
    entityType: 'hospital' | 'hmo';
    entityName: string;
    currency: string;
}

export default function EntityAccountDashboard({ show, onClose, entityId, entityType, entityName, currency }: Props) {
    const [loading, setLoading] = useState(false);
    const [data, setData] = useState<any>(null);
    const [selectedDoctorId, setSelectedDoctorId] = useState<string>('');
    const [startDate, setStartDate] = useState<string>('');
    const [endDate, setEndDate] = useState<string>('');
    const [selectedTx, setSelectedTx] = useState<any>(null);
    const [actionModal, setActionModal] = useState<'payment' | 'discount' | 'order_payment' | null>(null);

    const { data: formData, setData: setFormData, post, processing, errors, reset, clearErrors, setError } = useForm({
        source_type: entityType === 'hospital' ? 'Hospital' : 'HMO',
        source_name: entityName,
        payment_method: 'Cash',
        fixed_amount: '',
        discount_percentage: '',
    });

    useEffect(() => {
        if (show && entityId) {
            if (!selectedDoctorId) {
                setFormData(prev => ({
                    ...prev,
                    source_name: entityName,
                    source_type: entityType === 'hospital' ? 'Hospital' : 'HMO'
                }));
            }
            fetchData();
        }
    }, [show, entityId, selectedDoctorId, startDate, endDate]);

    const handleDoctorSelect = (docId: string) => {
        setSelectedDoctorId(docId);
        if (docId && data?.doctors) {
            const doc = data.doctors.find((d: any) => d.id === docId);
            if (doc) {
                setFormData(prev => ({
                    ...prev,
                    source_type: 'Doctor',
                    source_name: doc.name
                }));
            }
        } else {
            setFormData(prev => ({
                ...prev,
                source_type: entityType === 'hospital' ? 'Hospital' : 'HMO',
                source_name: entityName
            }));
        }
    };

    const fetchData = async () => {
        if (!entityId) return;
        
        setLoading(true);
        try {
            const endpoint = entityType === 'hospital' 
                ? route('hospitals.details', entityId) 
                : route('hmos.details', entityId);
                
            const params: any = {};
            if (selectedDoctorId) params.doctor_id = selectedDoctorId;
            if (startDate) params.start_date = startDate;
            if (endDate) params.end_date = endDate;
            
            const response = await axios.get(endpoint as string, { params });
            setData(response.data);
        } catch (error) {
            console.error('Failed to fetch details', error);
        }
        setLoading(false);
    };

    const handleActionSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        
        if (actionModal === 'order_payment' && selectedTx) {
            router.post(route('payments.store-batch'), {
                order_number: selectedTx.order_number,
                amount_paid: formData.fixed_amount,
                payment_method: formData.payment_method,
                payment_date: new Date().toISOString().split('T')[0],
                notes: 'Payment via Account Dashboard'
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    setActionModal(null);
                    setSelectedTx(null);
                    reset('fixed_amount', 'discount_percentage', 'payment_method');
                    fetchData(); 
                },
                onError: (errs) => {
                    if (errs.amount_paid) setError('fixed_amount', errs.amount_paid);
                    if (errs.payment_method) setError('payment_method', errs.payment_method);
                }
            });
            return;
        }

        const endpoint = actionModal === 'payment' ? route('accounting.batch-pay') : route('accounting.batch-discount');
        
        post(endpoint, {
            onSuccess: () => {
                setActionModal(null);
                reset('fixed_amount', 'discount_percentage', 'payment_method');
                fetchData(); // Refresh data after action
            }
        });
    };

    const handleMainClose = () => {
        // Prevent closing the main modal if a sub-modal is open.
        // Headless UI sometimes bubbles click events from siblings, treating them as "outside" clicks.
        if (selectedTx || actionModal) return;
        onClose();
    };

    if (!show) return null;

    const currentEntityDisplay = formData.source_type === 'Doctor' ? `Doctor ${formData.source_name}` : entityName;

    return (
        <>
            <Modal show={show} onClose={handleMainClose} maxWidth="6xl">
                <div className="bg-gray-50 dark:bg-gray-900 min-h-[70vh] flex flex-col">
                    {/* Header */}
                    <div className="bg-white dark:bg-gray-800 px-6 py-4 border-b dark:border-gray-700 flex justify-between items-center sticky top-0 z-10">
                        <div>
                            <h2 className="text-xl font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                {entityType === 'hospital' ? '🏥 Hospital Account' : '🏢 HMO Account'}: 
                                <span className="text-indigo-600 dark:text-indigo-400">{entityName}</span>
                            </h2>
                        </div>
                        <div className="flex items-center gap-4">
                            <div className="flex items-center gap-2 bg-gray-50 dark:bg-gray-700/50 p-1.5 rounded-lg border border-gray-200 dark:border-gray-600">
                                <Calendar className="h-4 w-4 text-gray-500 ml-2" />
                                <input
                                    type="date"
                                    value={startDate}
                                    onChange={(e) => setStartDate(e.target.value)}
                                    className="bg-transparent border-none text-sm text-gray-700 dark:text-gray-300 focus:ring-0 p-1"
                                    title="Start Date"
                                />
                                <span className="text-gray-400">-</span>
                                <input
                                    type="date"
                                    value={endDate}
                                    onChange={(e) => setEndDate(e.target.value)}
                                    className="bg-transparent border-none text-sm text-gray-700 dark:text-gray-300 focus:ring-0 p-1"
                                    title="End Date"
                                />
                                {(startDate || endDate) && (
                                    <button 
                                        onClick={() => { setStartDate(''); setEndDate(''); }}
                                        className="p-1 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-full mr-1 transition-colors"
                                        title="Clear Dates"
                                    >
                                        <X className="h-3 w-3 text-gray-500" />
                                    </button>
                                )}
                            </div>
                            <button onClick={onClose} className="p-2 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-full">
                                <X className="h-5 w-5 text-gray-500" />
                            </button>
                        </div>
                    </div>

                    <div className="flex-1 p-6 overflow-y-auto">
                        {loading && !data ? (
                            <div className="flex justify-center items-center h-40">
                                <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600"></div>
                            </div>
                        ) : data ? (
                            <div className="space-y-6">
                                {/* Stats Row */}
                                <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                                    <div className="bg-white dark:bg-gray-800 p-6 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
                                        <div className="flex items-center justify-between mb-2">
                                            <span className="text-gray-500 dark:text-gray-400 text-xs font-bold uppercase tracking-wider">{selectedDoctorId ? 'Doctor\'s Billed' : 'Total Billed'}</span>
                                            <TrendingUp className="h-5 w-5 text-gray-400" />
                                        </div>
                                        <div className="text-2xl font-black text-gray-900 dark:text-white">
                                            {currency}{Number(data.stats.total_billed).toLocaleString()}
                                        </div>
                                    </div>
                                    <div className="bg-white dark:bg-gray-800 p-6 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
                                        <div className="flex items-center justify-between mb-2">
                                            <span className="text-emerald-600 dark:text-emerald-400 text-xs font-bold uppercase tracking-wider">{selectedDoctorId ? 'Doctor\'s Paid' : 'Total Paid'}</span>
                                            <ArrowUpCircle className="h-5 w-5 text-emerald-500" />
                                        </div>
                                        <div className="text-2xl font-black text-emerald-700 dark:text-emerald-400">
                                            {currency}{Number(data.stats.total_paid).toLocaleString()}
                                        </div>
                                    </div>
                                    <div className="bg-rose-50 dark:bg-rose-900/20 p-6 rounded-xl border border-rose-200 dark:border-rose-800">
                                        <div className="flex items-center justify-between mb-2">
                                            <span className="text-rose-600 dark:text-rose-400 text-xs font-bold uppercase tracking-wider">{selectedDoctorId ? 'Doctor\'s Balance' : 'Outstanding Balance'}</span>
                                            <DollarSign className="h-5 w-5 text-rose-500" />
                                        </div>
                                        <div className="text-2xl font-black text-rose-700 dark:text-rose-300">
                                            {currency}{Number(data.stats.outstanding).toLocaleString()}
                                        </div>
                                    </div>
                                </div>

                                {/* Action Buttons */}
                                <div className="flex gap-4">
                                    <PrimaryButton 
                                        onClick={() => { clearErrors(); setActionModal('payment'); }}
                                        className="bg-emerald-600 hover:bg-emerald-700 focus:bg-emerald-700 active:bg-emerald-800"
                                    >
                                        <CreditCard className="h-4 w-4 mr-2" /> 
                                        Receive Payment {selectedDoctorId ? '(Doctor)' : ''}
                                    </PrimaryButton>
                                    <SecondaryButton onClick={() => { clearErrors(); setActionModal('discount'); }}>
                                        <Percent className="h-4 w-4 mr-2" /> 
                                        Apply Discount {selectedDoctorId ? '(Doctor)' : ''}
                                    </SecondaryButton>
                                </div>

                                {/* Main Content Split */}
                                <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
                                    {/* Doctors List (Only for hospitals) */}
                                    {entityType === 'hospital' && (
                                        <div className="lg:col-span-1 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden flex flex-col max-h-[600px]">
                                            <div className="p-4 border-b dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50">
                                                <h3 className="font-bold text-gray-700 dark:text-gray-300 flex items-center gap-2">
                                                    <User className="h-4 w-4" /> Doctors
                                                </h3>
                                            </div>
                                            <div className="overflow-y-auto flex-1">
                                                <button 
                                                    onClick={() => handleDoctorSelect('')}
                                                    className={`w-full text-left px-4 py-3 border-b dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-750 transition-colors flex items-center justify-between ${!selectedDoctorId ? 'bg-indigo-50 dark:bg-indigo-900/20 text-indigo-700 dark:text-indigo-300 font-medium' : 'text-gray-600 dark:text-gray-400'}`}
                                                >
                                                    All Doctors
                                                    {!selectedDoctorId && <ChevronRight className="h-4 w-4" />}
                                                </button>
                                                {data.doctors.map((doc: any) => (
                                                    <button 
                                                        key={doc.id}
                                                        onClick={() => handleDoctorSelect(doc.id)}
                                                        className={`w-full text-left px-4 py-3 border-b dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-750 transition-colors flex items-center justify-between ${selectedDoctorId === doc.id ? 'bg-indigo-50 dark:bg-indigo-900/20 text-indigo-700 dark:text-indigo-300 font-medium' : 'text-gray-600 dark:text-gray-400'}`}
                                                    >
                                                        {doc.name}
                                                        {selectedDoctorId === doc.id && <ChevronRight className="h-4 w-4" />}
                                                    </button>
                                                ))}
                                                {data.doctors.length === 0 && (
                                                    <div className="p-4 text-sm text-gray-500 italic text-center">No doctors registered.</div>
                                                )}
                                            </div>
                                        </div>
                                    )}

                                    {/* Transactions List */}
                                    <div className={`${entityType === 'hospital' ? 'lg:col-span-3' : 'lg:col-span-4'} bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden flex flex-col max-h-[600px]`}>
                                        <div className="p-4 border-b dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 flex justify-between items-center">
                                            <h3 className="font-bold text-gray-700 dark:text-gray-300 flex items-center gap-2">
                                                <FileText className="h-4 w-4" /> 
                                                {entityType === 'hospital' && selectedDoctorId ? 'Doctor\'s Test Orders' : 'All Test Orders'}
                                            </h3>
                                        </div>
                                        <div className="overflow-auto flex-1 relative">
                                            {loading ? (
                                                <div className="absolute inset-0 bg-white/50 dark:bg-gray-800/50 flex justify-center pt-20 z-10">
                                                    <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600"></div>
                                                </div>
                                            ) : null}
                                            <table className="w-full text-left text-sm">
                                                <thead className="bg-gray-50 dark:bg-gray-900/80 sticky top-0 z-0">
                                                    <tr className="text-xs font-bold text-gray-500 uppercase">
                                                        <th className="py-3 px-4">Date</th>
                                                        <th className="py-3 px-4">Order #</th>
                                                        <th className="py-3 px-4">Patient</th>
                                                        {entityType === 'hospital' && !selectedDoctorId && <th className="py-3 px-4">Doctor</th>}
                                                        <th className="py-3 px-4 text-right">Billed ({currency})</th>
                                                        <th className="py-3 px-4 text-right">Balance ({currency})</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-gray-100 dark:divide-gray-700/50">
                                                    {data.transactions.length > 0 ? data.transactions.map((tx: any, idx: number) => {
                                                        const balance = (Number(tx.total_price) - Number(tx.total_discount)) - Number(tx.total_paid);
                                                        return (
                                                            <tr 
                                                                key={idx} 
                                                                onClick={() => setSelectedTx(tx)}
                                                                className="hover:bg-indigo-50 dark:hover:bg-indigo-900/20 transition-colors cursor-pointer group"
                                                            >
                                                                <td className="py-3 px-4 text-gray-500 whitespace-nowrap">
                                                                    {formatDate(tx.ordered_at)}
                                                                </td>
                                                                <td className="py-3 px-4 font-mono font-medium text-indigo-600 dark:text-indigo-400 group-hover:underline">
                                                                    {tx.order_number}
                                                                </td>
                                                                <td className="py-3 px-4 font-medium text-gray-800 dark:text-gray-200">
                                                                    {tx.patient_name}
                                                                </td>
                                                                {entityType === 'hospital' && !selectedDoctorId && (
                                                                    <td className="py-3 px-4 text-gray-500">
                                                                        {tx.doctor_name}
                                                                    </td>
                                                                )}
                                                                <td className="py-3 px-4 text-right font-medium text-gray-900 dark:text-gray-100">
                                                                    <div>{Number(tx.total_price - (tx.total_discount || 0)).toLocaleString()}</div>
                                                                    {Number(tx.total_discount) > 0 && (
                                                                        <div className="text-[10px] text-gray-400">
                                                                            <span className="line-through">{Number(tx.total_price).toLocaleString()}</span>
                                                                            <span className="text-emerald-600 font-bold ml-1">(-{Number(tx.total_discount).toLocaleString()})</span>
                                                                        </div>
                                                                    )}
                                                                </td>
                                                                <td className={`py-3 px-4 text-right font-bold ${balance > 0 ? 'text-rose-600' : 'text-emerald-500'}`}>
                                                                    {balance.toLocaleString()}
                                                                </td>
                                                            </tr>
                                                        );
                                                    }) : (
                                                        <tr>
                                                            <td colSpan={6} className="py-12 text-center text-gray-400 italic">No tests found.</td>
                                                        </tr>
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        ) : null}
                    </div>
                </div>
            </Modal>

            {/* Test Details Popup */}
            <Modal show={!!selectedTx} onClose={() => setSelectedTx(null)} maxWidth="xl">
                <div className="p-6">
                    <h2 className="text-lg font-bold text-gray-900 dark:text-gray-100 border-b dark:border-gray-700 pb-3 flex justify-between">
                        <span>Order Tests: <span className="font-mono text-indigo-600 dark:text-indigo-400">{selectedTx?.order_number}</span></span>
                        <span className="text-sm font-normal text-gray-500">{selectedTx ? formatDate(selectedTx.ordered_at) : ''}</span>
                    </h2>
                    
                    <div className="mt-4 bg-gray-50 dark:bg-gray-900/50 rounded-lg p-4 mb-4 flex justify-between">
                        <div>
                            <p className="text-xs text-gray-500 uppercase font-bold mb-1">Patient</p>
                            <p className="font-medium dark:text-white">{selectedTx?.patient_name}</p>
                        </div>
                        {selectedTx?.doctor_name && (
                            <div className="text-right">
                                <p className="text-xs text-gray-500 uppercase font-bold mb-1">Doctor</p>
                                <p className="font-medium dark:text-white">{selectedTx?.doctor_name}</p>
                            </div>
                        )}
                    </div>

                    <div className="max-h-[50vh] overflow-y-auto">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="border-b dark:border-gray-700">
                                    <th className="py-2 px-2 text-xs font-bold text-gray-500 uppercase">Test Name</th>
                                    <th className="py-2 px-2 text-xs font-bold text-gray-500 uppercase text-right">Price ({currency})</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-700 text-sm">
                                {selectedTx?.tests?.map((t: any, i: number) => (
                                    <tr key={i} className="hover:bg-gray-50 dark:hover:bg-gray-800">
                                        <td className="py-3 px-2 text-gray-800 dark:text-gray-200">{t.name}</td>
                                        <td className="py-3 px-2 text-gray-900 dark:text-gray-100 font-medium text-right">
                                            {t.discount && Number(t.discount) > 0 ? (
                                                <>
                                                    <span className="line-through text-xs text-gray-400 mr-1.5">{Number(t.price).toLocaleString()}</span>
                                                    <span className="font-bold">{Number(t.net_price ?? (t.price - t.discount)).toLocaleString()}</span>
                                                </>
                                            ) : (
                                                Number(t.price).toLocaleString()
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t-2 border-gray-200 dark:border-gray-700">
                                <tr>
                                    <td className="py-3 px-2 font-bold text-right text-gray-700 dark:text-gray-300">Net Billed:</td>
                                    <td className="py-3 px-2 font-bold text-right text-gray-900 dark:text-white">{selectedTx ? Number(selectedTx.total_price - (selectedTx.total_discount || 0)).toLocaleString() : 0}</td>
                                </tr>
                                {Number(selectedTx?.total_discount) > 0 && (
                                    <tr>
                                        <td className="py-1 px-2 text-sm font-bold text-right text-gray-500">Discount:</td>
                                        <td className="py-1 px-2 text-sm font-bold text-right text-emerald-600">-{Number(selectedTx.total_discount).toLocaleString()}</td>
                                    </tr>
                                )}
                                <tr>
                                    <td className="py-1 px-2 text-sm font-bold text-right text-gray-500">Paid:</td>
                                    <td className="py-1 px-2 text-sm font-bold text-right text-emerald-600">-{Number(selectedTx?.total_paid).toLocaleString()}</td>
                                </tr>
                                <tr>
                                    <td className="py-3 px-2 font-black text-right text-rose-600 uppercase tracking-wider">Balance:</td>
                                    <td className="py-3 px-2 font-black text-right text-rose-600">{selectedTx ? ((Number(selectedTx.total_price) - Number(selectedTx.total_discount)) - Number(selectedTx.total_paid)).toLocaleString() : 0}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div className="mt-6 flex justify-between items-center">
                        <div>
                            {Number(selectedTx?.total_price) - Number(selectedTx?.total_discount) - Number(selectedTx?.total_paid) > 0 && (
                                <PrimaryButton 
                                    onClick={() => { clearErrors(); setActionModal('order_payment'); }}
                                    className="bg-emerald-600 hover:bg-emerald-700 focus:bg-emerald-700 active:bg-emerald-800"
                                >
                                    <CreditCard className="h-4 w-4 mr-2" /> Pay for this Order
                                </PrimaryButton>
                            )}
                        </div>
                        <SecondaryButton onClick={() => setSelectedTx(null)}>Close</SecondaryButton>
                    </div>
                </div>
            </Modal>

            {/* Payment Modal */}
            <Modal show={actionModal === 'payment' || actionModal === 'order_payment'} onClose={() => setActionModal(null)} maxWidth="md">
                <form onSubmit={handleActionSubmit} className="p-6">
                    <h2 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
                        <CreditCard className="h-5 w-5 text-emerald-500" /> Receive Payment
                    </h2>
                    <p className="text-sm text-gray-500 dark:text-gray-400 mb-4">
                        {actionModal === 'order_payment' ? (
                            <>Record a payment specifically for Order <strong className="text-indigo-600 dark:text-indigo-400 font-mono">{selectedTx?.order_number}</strong>.</>
                        ) : (
                            <>Record a bulk payment for <strong className="text-gray-700 dark:text-gray-300">{currentEntityDisplay}</strong>. 
                            This payment will be automatically distributed to pay off their oldest unpaid test orders first.</>
                        )}
                    </p>
                    
                    <div className="space-y-4">
                        <div>
                            <InputLabel htmlFor="fixed_amount" value={`Amount to Pay (${currency})`} />
                            <TextInput
                                id="fixed_amount"
                                type="number"
                                className="mt-1 block w-full text-lg font-medium"
                                value={formData.fixed_amount}
                                onChange={(e) => setFormData('fixed_amount', e.target.value)}
                                required
                                min="1"
                                placeholder={`e.g. 50000`}
                            />
                            <InputError message={errors.fixed_amount} className="mt-2" />
                        </div>
                        
                        <div>
                            <InputLabel htmlFor="payment_method" value="Payment Method" />
                            <select
                                id="payment_method"
                                className="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                                value={formData.payment_method}
                                onChange={(e) => setFormData('payment_method', e.target.value)}
                            >
                                <option value="Cash">Cash</option>
                                <option value="POS">POS</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                            </select>
                            <InputError message={errors.payment_method} className="mt-2" />
                        </div>
                    </div>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton onClick={() => setActionModal(null)}>Cancel</SecondaryButton>
                        <PrimaryButton disabled={processing} className="bg-emerald-600 hover:bg-emerald-700">
                            Process Payment
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>

            {/* Discount Modal */}
            <Modal show={actionModal === 'discount'} onClose={() => setActionModal(null)} maxWidth="md">
                <form onSubmit={handleActionSubmit} className="p-6">
                    <h2 className="text-lg font-bold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
                        <Percent className="h-5 w-5 text-indigo-500" /> Apply Batch Discount
                    </h2>
                    <p className="text-sm text-gray-500 dark:text-gray-400 mb-4">
                        Apply a percentage discount to ALL currently unpaid or partially paid orders for <strong className="text-gray-700 dark:text-gray-300">{currentEntityDisplay}</strong>.
                    </p>
                    
                    <div className="space-y-4">
                        <div>
                            <InputLabel htmlFor="discount_percentage" value="Discount Percentage (%)" />
                            <TextInput
                                id="discount_percentage"
                                type="number"
                                className="mt-1 block w-full text-lg font-medium"
                                value={formData.discount_percentage}
                                onChange={(e) => setFormData('discount_percentage', e.target.value)}
                                required
                                min="0.01"
                                max="100"
                                step="0.01"
                                placeholder={`e.g. 10`}
                            />
                            <InputError message={errors.discount_percentage} className="mt-2" />
                        </div>
                    </div>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton onClick={() => setActionModal(null)}>Cancel</SecondaryButton>
                        <PrimaryButton disabled={processing}>
                            Apply Discount
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </>
    );
}
