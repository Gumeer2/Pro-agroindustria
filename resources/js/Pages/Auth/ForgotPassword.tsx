import InputError from "@/Components/InputError";
import PrimaryButton from "@/Components/PrimaryButton";
import TextInput from "@/Components/TextInput";
import GuestLayout from "@/Layouts/GuestLayout";
import { Head, Link, useForm } from "@inertiajs/react";
import { FormEventHandler } from "react";

export default function ForgotPassword({ status }: { status?: string }) {
    const { data, setData, post, processing, errors } = useForm({
        email: "",
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route("password.email"));
    };

    return (
        <GuestLayout>
            <Head title="Recuperar Contraseña" />

            <h2 className="text-lg font-bold text-gray-800 mb-2">
                ¿Olvidaste tu contraseña?
            </h2>

            <div className="mb-4 text-sm text-gray-600">
                Ingresa tu correo electrónico registrado y te enviaremos un{" "}
                <strong>código de 6 dígitos</strong> para que puedas establecer
                una nueva contraseña.
            </div>

            {status && (
                <div className="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-sm font-medium text-emerald-700">
                    {status}
                </div>
            )}

            <form onSubmit={submit}>
                <label
                    htmlFor="email"
                    className="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1"
                >
                    Correo electrónico
                </label>
                <TextInput
                    id="email"
                    type="email"
                    name="email"
                    value={data.email}
                    placeholder="correo@ejemplo.com"
                    className="mt-1 block w-full"
                    isFocused={true}
                    onChange={(e) => setData("email", e.target.value)}
                />

                <InputError message={errors.email} className="mt-2" />

                <div className="mt-5 flex items-center justify-between">
                    <Link
                        href={route("login")}
                        className="text-sm text-gray-600 underline hover:text-gray-900"
                    >
                        Volver al inicio de sesión
                    </Link>

                    <PrimaryButton disabled={processing}>
                        Enviar código
                    </PrimaryButton>
                </div>
            </form>
        </GuestLayout>
    );
}
