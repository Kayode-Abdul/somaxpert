import React, { useState, useEffect } from 'react';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import axios from 'axios';

interface Props {
    show: boolean;
    onClose: () => void;
    onVerified: () => void;
    actionType: string;
}

export default function OtpVerificationModal({ show, onClose, onVerified, actionType }: Props) {
    const [otpCode, setOtpCode] = useState('');
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    const [cooldown, setCooldown] = useState(0);

    useEffect(() => {
        let timer: ReturnType<typeof setTimeout> | undefined;
        if (cooldown > 0) {
            timer = setTimeout(() => setCooldown(cooldown - 1), 1000);
        }
        return () => {
            if (timer !== undefined) clearTimeout(timer);
        };
    }, [cooldown]);

    const handleSendOtp = async () => {
        setLoading(true);
        setError('');
        try {
            await axios.post(route('otp.send'), { action: actionType });
            setCooldown(60); // 60 seconds cooldown
        } catch (err: any) {
            setError(err.response?.data?.message || 'Failed to send OTP. Please try again.');
        } finally {
            setLoading(false);
        }
    };

    // Auto-send OTP when modal opens if not already requested
    useEffect(() => {
        if (show && cooldown === 0) {
            handleSendOtp();
        }
    }, [show]);

    const handleVerify = async (e: React.FormEvent) => {
        e.preventDefault();
        setLoading(true);
        setError('');
        
        try {
            await axios.post(route('otp.verify'), { 
                action: actionType, 
                otp_code: otpCode 
            });
            onVerified();
        } catch (err: any) {
            setError(err.response?.data?.message || 'Invalid OTP. Please try again.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <Modal show={show} onClose={onClose}>
            <form onSubmit={handleVerify} className="p-6">
                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                    Security Verification
                </h2>

                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    To continue with this action, please enter the 6-digit verification code sent to your registered email address.
                </p>

                <div className="mt-6">
                    <TextInput
                        id="otp_code"
                        type="text"
                        name="otp_code"
                        value={otpCode}
                        onChange={(e) => setOtpCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                        className="mt-1 block w-full text-center tracking-[0.5em] text-2xl"
                        placeholder="------"
                        required
                        autoFocus
                        maxLength={6}
                    />

                    <InputError message={error} className="mt-2" />
                </div>

                <div className="mt-6 flex justify-between items-center">
                    <button
                        type="button"
                        onClick={handleSendOtp}
                        disabled={cooldown > 0 || loading}
                        className="text-sm text-indigo-600 dark:text-indigo-400 hover:text-indigo-900 disabled:opacity-50"
                    >
                        {cooldown > 0 ? `Resend code in ${cooldown}s` : 'Resend Code'}
                    </button>

                    <div className="flex gap-3">
                        <SecondaryButton onClick={onClose}>Cancel</SecondaryButton>
                        <PrimaryButton disabled={otpCode.length < 6 || loading}>
                            Verify Code
                        </PrimaryButton>
                    </div>
                </div>
            </form>
        </Modal>
    );
}
