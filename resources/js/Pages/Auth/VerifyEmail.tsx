import InputError from "@/Components/InputError";
import InputLabel from "@/Components/InputLabel";
import PrimaryButton from "@/Components/PrimaryButton";
import TextInput from "@/Components/TextInput";
import GuestLayout from "@/Layouts/GuestLayout";
import { Head, Link, useForm } from "@inertiajs/react";
import { FormEventHandler } from "react";

export default function VerifyEmail({ status }: { status?: string }) {
    const { data, setData, post, processing, errors } = useForm({
        code: "",
    });

    const resendForm = useForm({});

    const submitCode: FormEventHandler = (e) => {
        e.preventDefault();
        post(route("verification.code"));
    };

    const resendCode = () => {
        resendForm.post(route("verification.send"));
    };

    return (
        <GuestLayout>
            <Head title="Verificación de Correo" />

            <h2 className="text-lg font-bold text-gray-800 mb-2">
                Verifica tu correo electrónico
            </h2>

            <div className="mb-4 text-sm text-gray-600">
                Antes de continuar, ingresa el{" "}
                <strong>código de 6 dígitos</strong> que enviamos a tu correo
                electrónico. Si no lo recibiste, puedes solicitar uno nuevo.
            </div>

            {(status === "verification-code-sent" || status === "verification-link-sent") && (
                <div className="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-medium text-emerald-700">
                    Hemos enviado un nuevo código de 6 dígitos a tu correo electrónico.
                </div>
            )}

            <form onSubmit={submitCode} className="space-y-4">
                <div>
                    <InputLabel htmlFor="code" value="Código de verificación" />
                    <TextInput
                        id="code"
                        type="text"
                        inputMode="numeric"
                        maxLength={6}
                        value={data.code}
                        placeholder="000000"
                        className="mt-1 block w-full tracking-[0.4em] text-center font-bold text-lg"
                        isFocused={true}
                        onChange={(e) =>
                            setData("code", e.target.value.replace(/\D/g, "").slice(0, 6))
                        }
                    />
                    <InputError message={errors.code} className="mt-2" />
                </div>

                <div className="flex items-center justify-between pt-2">
                    <PrimaryButton disabled={processing}>
                        Verificar correo
                    </PrimaryButton>

                    <button
                        type="button"
                        onClick={resendCode}
                        disabled={resendForm.processing}
                        className="text-xs font-semibold text-blue-600 hover:text-blue-800 underline disabled:opacity-50"
                    >
                        Reenviar código
                    </button>

                    <Link
                        href={route("logout")}
                        method="post"
                        as="button"
                        className="rounded-md text-xs text-gray-600 underline hover:text-gray-900"
                    >
                        Cerrar sesión
                    </Link>
                </div>
            </form>
        </GuestLayout>
    );
}
