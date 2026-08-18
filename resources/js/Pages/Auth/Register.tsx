import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState, useEffect } from 'react';
import { Building2, User, Eye, EyeOff, Key, CheckCircle, AlertCircle, ShoppingCart } from 'lucide-react';
import axios from 'axios';

export default function Register({ freeTrialDays = 0 }: { freeTrialDays?: number }) {
    const queryParams = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null;
    const keyParam = queryParams ? queryParams.get('key') || '' : '';

    const { data, setData, post, processing, errors, reset } = useForm({
        lab_name: '',
        lab_email: '',
        lab_address: '',
        first_name: '',
        last_name: '',
        email: '',
        password: '',
        password_confirmation: '',
        activation_key: keyParam,
    });

    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);

    const [isKeyVerified, setIsKeyVerified] = useState(false);
    const [verificationError, setVerificationError] = useState<string | null>(null);
    const [verifying, setVerifying] = useState(false);
    const [keySuccessMessage, setKeySuccessMessage] = useState<string | null>(null);

    useEffect(() => {
        if (keyParam) {
            verifyActivationKey(keyParam);
        }
    }, [keyParam]);

    const verifyActivationKey = (key: string) => {
        if (!key) return;
        setVerifying(true);
        setVerificationError(null);
        setKeySuccessMessage(null);

        axios.post(route('register.verify-key'), {
            activation_key: key
        })
        .then((response) => {
            setVerifying(false);
            if (response.data.valid) {
                setIsKeyVerified(true);
                setKeySuccessMessage(response.data.message);
            } else {
                setIsKeyVerified(false);
                setVerificationError(response.data.message || 'Key is invalid.');
            }
        })
        .catch((err) => {
            setVerifying(false);
            setIsKeyVerified(false);
            setVerificationError(err.response?.data?.message || 'Verification failed. Please check key.');
        });
    };

    const handleKeyChange = (value: string) => {
        handleKeyChangeAction(value);
    };

    const handleKeyChangeAction = (value: string) => {
        setData('activation_key', value);
        setIsKeyVerified(false);
        setVerificationError(null);
        setKeySuccessMessage(null);
    };

    const triggerManualVerify = () => {
        verifyActivationKey(data.activation_key);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        
        // If they entered a key, or if trial is disabled, they MUST verify a key
        if ((data.activation_key.trim().length > 0 || freeTrialDays <= 0) && !isKeyVerified) {
            setVerificationError('You must verify your activation key before submitting.');
            return;
        }

        post(route('register'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout>
            <Head title="Register New Laboratory" />

            <form onSubmit={submit}>
                {/* Activation Key Verification Section - Hidden if trial active */}
                {freeTrialDays <= 0 && (
                    <div className="mb-6 pb-6 border-b border-gray-200 dark:border-gray-700">
                        <div className="flex justify-between items-center mb-4">
                            <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center">
                                <Key className="w-5 h-5 mr-2 text-[#3e8189] dark:text-[#51cbce]" />
                                Activation Key *
                            </h3>
                            <Link
                                href={route('purchase-key.show')}
                                className="inline-flex items-center gap-1 text-xs font-bold text-[#3e8189] hover:text-[#3e8189]/80 dark:text-[#51cbce] dark:hover:text-[#51cbce]/80"
                            >
                                <ShoppingCart className="w-3.5 h-3.5" />
                                Buy Activation Key
                            </Link>
                        </div>

                        <div className="space-y-4">
                            <div className="flex gap-2">
                                <div className="flex-1">
                                    <TextInput
                                        id="activation_key"
                                        name="activation_key"
                                        value={data.activation_key}
                                        placeholder="LAB-XXXX-YYYY-ZZZZ"
                                        className="block w-full font-mono font-bold tracking-wider"
                                        onChange={(e) => handleKeyChange(e.target.value)}
                                        required={freeTrialDays <= 0}
                                    />
                                </div>
                                <button
                                    type="button"
                                    onClick={triggerManualVerify}
                                    disabled={verifying || !data.activation_key || isKeyVerified}
                                    className="px-4 py-2 bg-[#3e8189] hover:bg-[#3e8189]/80 text-white font-bold text-sm rounded-lg transition disabled:opacity-50"
                                >
                                    {verifying ? 'Checking...' : isKeyVerified ? 'Verified' : 'Verify Key'}
                                </button>
                            </div>
                            <InputError message={errors.activation_key} className="mt-2" />

                            {/* Inline Messages */}
                            {keySuccessMessage && (
                                <div className="p-3 bg-green-50 dark:bg-green-950/20 border border-green-200 dark:border-green-900 rounded-xl flex items-center gap-2 text-xs text-green-700 dark:text-green-400">
                                    <CheckCircle className="w-4 h-4 text-green-500 shrink-0" />
                                    <span>{keySuccessMessage}</span>
                                </div>
                            )}

                            {verificationError && (
                                <div className="p-3 bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-900 rounded-xl flex items-center gap-2 text-xs text-red-600 dark:text-red-400">
                                    <AlertCircle className="w-4 h-4 text-red-500 shrink-0" />
                                    <span>{verificationError}</span>
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* Laboratory Details */}
                <div className="mb-6 pb-6 border-b border-gray-200 dark:border-gray-700">
                    <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center mb-4">
                        <Building2 className="w-5 h-5 mr-2 text-indigo-500" />
                        Laboratory Details
                    </h3>

                    <div className="space-y-4">
                        <div>
                            <InputLabel htmlFor="lab_name" value="Laboratory Name *" />
                            <TextInput
                                id="lab_name"
                                name="lab_name"
                                value={data.lab_name}
                                className="mt-1 block w-full"
                                autoComplete="organization"
                                onChange={(e) => setData('lab_name', e.target.value)}
                                required
                            />
                            <InputError message={errors.lab_name} className="mt-2" />
                        </div>

                        <div>
                            <InputLabel htmlFor="lab_email" value="Laboratory Email (Optional)" />
                            <TextInput
                                id="lab_email"
                                name="lab_email"
                                type="email"
                                value={data.lab_email}
                                className="mt-1 block w-full"
                                onChange={(e) => setData('lab_email', e.target.value)}
                            />
                            <InputError message={errors.lab_email} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="lab_address" value="Laboratory Address (Optional)" />
                            <TextInput
                                id="lab_address"
                                name="lab_address"
                                value={data.lab_address}
                                className="mt-1 block w-full"
                                onChange={(e) => setData('lab_address', e.target.value)}
                            />
                            <InputError message={errors.lab_address} className="mt-2" />
                        </div>
                    </div>
                </div>

                {/* Administrator Account */}
                <div className="mb-6">
                    <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center mb-4">
                        <User className="w-5 h-5 mr-2 text-green-500" />
                        Administrator Account
                    </h3>

                    <div className="flex gap-4 mb-4">
                        <div className="flex-1">
                            <InputLabel htmlFor="first_name" value="First Name *" />
                            <TextInput
                                id="first_name"
                                name="first_name"
                                value={data.first_name}
                                className="mt-1 block w-full"
                                autoComplete="given-name"
                                onChange={(e) => setData('first_name', e.target.value)}
                                required
                            />
                            <InputError message={errors.first_name} className="mt-2" />
                        </div>
                        <div className="flex-1">
                            <InputLabel htmlFor="last_name" value="Last Name" />
                            <TextInput
                                id="last_name"
                                name="last_name"
                                value={data.last_name}
                                className="mt-1 block w-full"
                                autoComplete="family-name"
                                onChange={(e) => setData('last_name', e.target.value)}
                            />
                            <InputError message={errors.last_name} className="mt-2" />
                        </div>
                    </div>

                    <div className="mt-4">
                        <InputLabel htmlFor="email" value="Email Address *" />
                        <TextInput
                            id="email"
                            type="email"
                            name="email"
                            value={data.email}
                            className="mt-1 block w-full"
                            autoComplete="username"
                            onChange={(e) => setData('email', e.target.value)}
                            required
                        />
                        <InputError message={errors.email} className="mt-2" />
                    </div>

                    <div className="mt-4">
                        <InputLabel htmlFor="password" value="Password *" />
                        <div className="relative">
                            <TextInput
                                id="password"
                                type={showPassword ? "text" : "password"}
                                name="password"
                                value={data.password}
                                className="mt-1 block w-full pr-10"
                                autoComplete="new-password"
                                onChange={(e) => setData('password', e.target.value)}
                                required
                            />
                            <button
                                type="button"
                                className="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-500 hover:text-gray-700"
                                onClick={() => setShowPassword(!showPassword)}
                            >
                                {showPassword ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
                            </button>
                        </div>
                        <InputError message={errors.password} className="mt-2" />
                    </div>

                    <div className="mt-4">
                        <InputLabel
                            htmlFor="password_confirmation"
                            value="Confirm Password *"
                        />
                        <div className="relative">
                            <TextInput
                                id="password_confirmation"
                                type={showConfirmPassword ? "text" : "password"}
                                name="password_confirmation"
                                value={data.password_confirmation}
                                className="mt-1 block w-full pr-10"
                                autoComplete="new-password"
                                onChange={(e) =>
                                    setData('password_confirmation', e.target.value)
                                }
                                required
                            />
                            <button
                                type="button"
                                className="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-500 hover:text-gray-700"
                                onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                            >
                                {showConfirmPassword ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
                            </button>
                        </div>
                        <InputError
                            message={errors.password_confirmation}
                            className="mt-2"
                        />
                    </div>
                </div>

                <div className="mt-4 flex items-center justify-end">
                    <Link
                        href={route('login')}
                        className="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:text-gray-400 dark:hover:text-gray-100 dark:focus:ring-offset-gray-800"
                    >
                        Already registered?
                    </Link>

                    <PrimaryButton className="ms-4" disabled={processing || ((data.activation_key.trim().length > 0 || freeTrialDays <= 0) && !isKeyVerified)}>
                        Register Lab
                    </PrimaryButton>
                </div>
            </form>
        </GuestLayout>
    );
}
