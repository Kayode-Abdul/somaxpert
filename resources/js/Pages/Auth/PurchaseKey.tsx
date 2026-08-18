import { PageProps } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import axios from 'axios';
import {
    Key,
    Mail,
    CreditCard,
    CheckCircle2,
    Copy,
    Check,
    ArrowLeft,
    Clock,
    AlertCircle,
    Download,
    Microscope
} from 'lucide-react';

interface Plan {
    duration_days: number;
    plan_name: string;
    price: string; // decimal
    keys_count: number;
}

export default function PurchaseKey({ paystackPublicKey, availablePlans }: PageProps<{ paystackPublicKey: string; availablePlans: Plan[] }>) {
    const [email, setEmail] = useState('');
    const [selectedPlan, setSelectedPlan] = useState<Plan | null>(null);
    const [copiedKey, setCopiedKey] = useState<string | null>(null);
    const [purchasedKey, setPurchasedKey] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    // Initialize selection to the first plan if available
    useEffect(() => {
        if (availablePlans.length > 0) {
            setSelectedPlan(availablePlans[0]);
        }
    }, [availablePlans]);

    const copyToClipboard = (keyStr: string) => {
        navigator.clipboard.writeText(keyStr);
        setCopiedKey(keyStr);
        setTimeout(() => setCopiedKey(null), 2000);
    };

    const handlePaystackPayment = () => {
        if (!email || !selectedPlan) {
            setError('Please enter a valid email address and select a plan.');
            return;
        }

        setError(null);
        setProcessing(true);

        const amountInKobo = Math.round(parseFloat(selectedPlan.price) * 100);

        // Fallback to mock checkout if Paystack public key is not set or placeholder
        if (!paystackPublicKey || paystackPublicKey.startsWith('pk_test_placeholder') || paystackPublicKey === '') {
            const mockReference = 'MOCK_' + Math.random().toString(36).substr(2, 9).toUpperCase();
            setTimeout(() => {
                completeCheckout(mockReference, selectedPlan.duration_days);
            }, 1500);
            return;
        }

        try {
            const handler = (window as any).PaystackPop.setup({
                key: paystackPublicKey,
                email: email,
                amount: amountInKobo,
                currency: 'NGN',
                ref: 'LIMS_' + Math.random().toString(36).substr(2, 9).toUpperCase(),
                callback: function (response: any) {
                    completeCheckout(response.reference, selectedPlan.duration_days);
                },
                onClose: function () {
                    setProcessing(false);
                    setError('Payment window closed. Please try again.');
                }
            });
            handler.openIframe();
        } catch (e: any) {
            setProcessing(false);
            setError('Could not initialize Paystack payment. Executing fallback mockup... ' + e.message);
            const mockReference = 'MOCK_ERR_FALLBACK_' + Math.random().toString(36).substr(2, 9).toUpperCase();
            completeCheckout(mockReference, selectedPlan.duration_days);
        }
    };

    const completeCheckout = (reference: string, durationDays: number) => {
        axios.post(route('purchase-key.checkout'), {
            reference: reference,
            duration_days: durationDays,
            email: email
        })
        .then((response) => {
            setProcessing(false);
            if (response.data.success) {
                setPurchasedKey(response.data.key);
            } else {
                setError(response.data.message || 'Verification failed.');
            }
        })
        .catch((err) => {
            setProcessing(false);
            setError(err.response?.data?.message || 'Verification request failed. Please check connection.');
        });
    };

    return (
        <>
            <Head title="Purchase LIMS Access Key" />
            
            <div className="min-h-screen bg-gray-50 text-gray-900 dark:bg-gray-950 dark:text-gray-100 flex flex-col justify-between transition-colors duration-200">
                {/* Navbar */}
                <nav className="bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-800 transition-colors">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                        <div className="flex h-16 justify-between items-center">
                            <Link href="/" className="flex items-center gap-2">
                                <ArrowLeft className="h-5 w-5 text-gray-500 hover:text-[#3e8189]" />
                                <span className="text-sm font-semibold text-gray-600 dark:text-gray-300">Back to Landing</span>
                            </Link>

                            <div className="flex items-center gap-3">
                                <img src="/somaxpert-logo-lone.png" className="h-9 w-auto object-contain" alt="somaXpert Icon" />
                                <span className="font-extrabold text-xl tracking-wider text-gray-900 dark:text-white">
                                    soma<span className="text-[#3e8189] dark:text-[#51cbce] font-light">Xpert</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </nav>

                <main className="flex-1 flex items-center justify-center p-6 my-10">
                    <div className="w-full max-w-4xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-3xl shadow-xl overflow-hidden grid grid-cols-1 lg:grid-cols-12">
                        
                        {/* Left Side: Summary info / Success state */}
                        <div className="lg:col-span-7 p-8 lg:p-12 flex flex-col justify-between">
                            {purchasedKey ? (
                                <div className="h-full flex flex-col justify-between animate-fade-in">
                                    <div>
                                        <div className="h-14 w-14 bg-green-100 dark:bg-green-950/40 text-green-600 dark:text-green-400 rounded-full flex items-center justify-center mb-6">
                                            <CheckCircle2 className="h-8 w-8" />
                                        </div>
                                        <h2 className="text-2xl lg:text-3xl font-black text-gray-900 dark:text-white mb-2">
                                            Payment Successful!
                                        </h2>
                                        <p className="text-sm text-gray-600 dark:text-gray-400 leading-relaxed mb-6">
                                            Your key has been allocated and is ready to use. Copy the key below to activate your laboratory during registration or from your lab dashboard settings.
                                        </p>

                                        <div className="bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 p-5 rounded-2xl mb-6">
                                            <span className="text-xs text-gray-400 dark:text-gray-500 uppercase font-bold tracking-wider">Your Access Key</span>
                                            <div className="flex items-center justify-between mt-2 gap-4">
                                                <span className="font-mono text-lg font-bold text-[#3e8189] dark:text-[#51cbce] tracking-wider">
                                                    {purchasedKey}
                                                </span>
                                                <button
                                                    onClick={() => copyToClipboard(purchasedKey)}
                                                    className="p-2 bg-white dark:bg-gray-700 hover:bg-gray-100 dark:hover:bg-gray-600 border border-gray-200 dark:border-gray-600 rounded-xl transition-all"
                                                    title="Copy Key"
                                                >
                                                    {copiedKey ? <Check className="h-5 w-5 text-green-500" /> : <Copy className="h-5 w-5 text-gray-500 dark:text-gray-300" />}
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div>
                                        <Link
                                            href={route('register') + `?key=${purchasedKey}`}
                                            className="w-full inline-flex items-center justify-center px-6 py-3.5 font-bold text-white bg-gradient-to-r from-[#3e8189] to-[#51cbce] rounded-xl hover:opacity-90 shadow-lg shadow-[#3e8189]/20 transition-all duration-150"
                                        >
                                            Continue to Lab Registration
                                            <ArrowLeft className="ml-2 h-4 w-4 rotate-180" />
                                        </Link>
                                        <p className="text-center text-xs text-gray-400 dark:text-gray-500 mt-3">
                                            We'll auto-fill this key for you on the signup page.
                                        </p>
                                    </div>
                                </div>
                            ) : (
                                <div>
                                    <h2 className="text-2xl lg:text-3xl font-black text-gray-900 dark:text-white mb-2">
                                        Activate Your LIMS Subscription
                                    </h2>
                                    <p className="text-sm text-gray-600 dark:text-gray-400 leading-relaxed mb-8">
                                        Choose a subscription plan below to generate your unique activation key. 
                                        Once your payment is verified via Paystack, your key will be generated instantly.
                                    </p>

                                    {availablePlans.length === 0 ? (
                                        <div className="p-6 bg-amber-50 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-900 rounded-2xl flex items-start gap-3">
                                            <AlertCircle className="h-5 w-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                                            <div>
                                                <h4 className="text-sm font-bold text-amber-800 dark:text-amber-300">No plans currently available</h4>
                                                <p className="text-xs text-amber-700 dark:text-amber-400 leading-relaxed mt-1">
                                                    There are no access keys listed for sale at the moment. Please contact the administrator to generate public purchase keys.
                                                </p>
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="space-y-4">
                                            <span className="text-xs text-gray-400 dark:text-gray-500 uppercase font-bold tracking-wider">Select Duration Plan</span>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                {availablePlans.map((plan) => {
                                                    const isSelected = selectedPlan?.duration_days === plan.duration_days;
                                                    return (
                                                        <button
                                                            key={plan.duration_days}
                                                            type="button"
                                                            onClick={() => setSelectedPlan(plan)}
                                                            className={`p-5 rounded-2xl border text-left transition-all ${
                                                                isSelected
                                                                    ? 'border-[#3e8189] bg-[#3e8189]/5 dark:border-[#51cbce] dark:bg-[#51cbce]/5 shadow-md ring-2 ring-[#3e8189]/20'
                                                                    : 'border-gray-200 bg-white hover:border-gray-300 dark:border-gray-800 dark:bg-gray-900 dark:hover:border-gray-700'
                                                            }`}
                                                        >
                                                            <div className="flex justify-between items-start mb-2">
                                                                <span className="font-bold text-sm text-gray-900 dark:text-white">
                                                                    {plan.plan_name}
                                                                </span>
                                                                <span className="px-2 py-0.5 text-[9px] font-extrabold uppercase bg-[#3e8189]/10 dark:bg-[#51cbce]/15 text-[#3e8189] dark:text-[#51cbce] rounded-md">
                                                                    {plan.duration_days} Days
                                                                </span>
                                                            </div>
                                                            <div className="flex items-baseline gap-1 mt-3">
                                                                <span className="text-xl font-black text-gray-900 dark:text-white">
                                                                    ₦{parseFloat(plan.price).toLocaleString(undefined, { minimumFractionDigits: 2 })}
                                                                </span>
                                                            </div>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        {!purchasedKey && (
                            <div className="lg:col-span-5 bg-gray-50 dark:bg-gray-900/50 p-8 lg:p-12 border-t lg:border-t-0 lg:border-l border-gray-200 dark:border-gray-800 flex flex-col justify-between">
                                <div>
                                    <h3 className="text-lg font-bold text-gray-900 dark:text-white mb-6">
                                        Billing Information
                                    </h3>

                                    {error && (
                                        <div className="p-4 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-900 rounded-xl flex items-start gap-2.5 text-xs text-red-600 dark:text-red-400 mb-6">
                                            <AlertCircle className="h-4 w-4 shrink-0" />
                                            <span>{error}</span>
                                        </div>
                                    )}

                                    <div className="space-y-4">
                                        <div>
                                            <label htmlFor="email" className="block text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">
                                                Your Email Address
                                            </label>
                                            <div className="relative">
                                                <input
                                                    id="email"
                                                    type="email"
                                                    value={email}
                                                    onChange={(e) => setEmail(e.target.value)}
                                                    placeholder="e.g. director@diagnosticlab.com"
                                                    className="w-full pl-10 pr-4 py-3 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-[#3e8189] dark:focus:ring-[#51cbce]"
                                                    required
                                                />
                                                <Mail className="absolute left-3.5 top-3.5 h-4.5 w-4.5 text-gray-400" />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div className="mt-8">
                                    <button
                                        type="button"
                                        onClick={handlePaystackPayment}
                                        disabled={processing || availablePlans.length === 0 || !email}
                                        className="w-full flex items-center justify-center gap-2 px-6 py-3.5 font-bold text-white bg-gradient-to-r from-[#3e8189] to-[#51cbce] hover:opacity-90 disabled:opacity-50 disabled:pointer-events-none rounded-xl shadow-lg shadow-[#3e8189]/10 hover:shadow-xl hover:scale-[1.01] active:scale-[0.99] transition-all"
                                    >
                                        <CreditCard className="h-5 w-5" />
                                        {processing ? 'Processing...' : 'Pay with Paystack'}
                                    </button>
                                    <p className="text-center text-[10px] text-gray-400 dark:text-gray-500 mt-3 leading-relaxed">
                                        Secure transaction managed by Paystack. Card, Bank Transfer, and USSD options supported.
                                    </p>
                                </div>
                            </div>
                        )}
                    </div>
                </main>

                <footer className="bg-white dark:bg-gray-950 border-t border-gray-200 dark:border-gray-900 py-6">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center text-xs text-gray-500 dark:text-gray-400">
                        <p>© {new Date().getFullYear()} LIMS Enterprise Laboratory Information Management System. All rights reserved.</p>
                    </div>
                </footer>
            </div>
        </>
    );
}
