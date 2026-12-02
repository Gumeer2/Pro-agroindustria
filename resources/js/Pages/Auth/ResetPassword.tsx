import InputError from "@/Components/InputError";
import InputLabel from "@/Components/InputLabel";
import PrimaryButton from "@/Components/PrimaryButton";
import TextInput from "@/Components/TextInput";
import GuestLayout from "@/Layouts/GuestLayout";
import { Head, Link, useForm } from "@inertiajs/react";
import { FormEventHandler } from "react";

export default function ResetPassword({
    email,
    status,
}: {
    token?: string;
    email?: string;
    status?: string;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: email || "",
        code: "",
        password: "",
        password_confirmation: "",
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route("password.store"), {
            onFinish: () => reset("password", "password_confirmation"),
        });
    };

    return (
        <GuestLayout>
            <Head title="Restablecer Contraseña" />

            <h2 className="text-lg font-bold text-gray-800 mb-2">
                Restablecer contraseña
            </h2>

            {status && (
                <div className="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-medium text-emerald-700">
                    {status}
                </div>
            )}

            <form onSubmit={submit} className="space-y-4">
                <div>
                    <InputLabel htmlFor="email" value="Correo electrónico" />

                    <TextInput
                        id="email"
                        type="email"
                        name="email"
                        value={data.email}
                        className="mt-1 block w-full"
                        autoComplete="username"
                        onChange={(e) => setData("email", e.target.value)}
                    />

                    <InputError message={errors.email} className="mt-2" />
                </div>

                <div>
                    <InputLabel htmlFor="code" value="Código de 6 dígitos" />

                    <TextInput
                        id="code"
                        type="text"
                        inputMode="numeric"
                        maxLength={6}
                        name="code"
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

                <div>
                    <InputLabel htmlFor="password" value="Nueva contraseña" />

                    <TextInput
                        id="password"
                        type="password"
                        name="password"
                        value={data.password}
                        className="mt-1 block w-full"
                        autoComplete="new-password"
                        onChange={(e) => setData("password", e.target.value)}
                    />

                    <InputError message={errors.password} className="mt-2" />
                </div>

                <div>
                    <InputLabel
                        htmlFor="password_confirmation"
                        value="Confirmar contraseña"
                    />

                    <TextInput
                        type="password"
                        id="password_confirmation"
                        name="password_confirmation"
                        value={data.password_confirmation}
                        className="mt-1 block w-full"
                        autoComplete="new-password"
                        onChange={(e) =>
                            setData("password_confirmation", e.target.value)
                        }
                    />

                    <InputError
                        message={errors.password_confirmation}
                        className="mt-2"
                    />
                </div>

                <div className="flex items-center justify-between pt-2">
                    <Link
                        href={route("password.request")}
                        className="text-xs text-gray-600 underline hover:text-gray-900"
                    >
                        Solicitar otro código
                    </Link>

                    <PrimaryButton disabled={processing}>
                        Cambiar contraseña
                    </PrimaryButton>
                </div>
            </form>
        </GuestLayout>
    );
}
