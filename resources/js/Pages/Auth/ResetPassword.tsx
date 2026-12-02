import InputError from "@/Components/InputError";
import TextInput from "@/Components/TextInput";
import { Head, Link, useForm, usePage } from "@inertiajs/react";
import { FormEventHandler } from "react";
import { Mail, KeyRound, Lock, ArrowRight, ArrowLeft, Loader2, Anchor } from "lucide-react";

export default function ResetPassword({
    email,
    status,
}: {
    token?: string;
    email?: string;
    status?: string;
}) {
    const { tenant } = (usePage().props as any) || {};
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
        <div className="relative min-h-screen w-full overflow-hidden flex items-center justify-center py-8">
            <Head title={`Restablecer Contraseña - ${tenant?.name || "VECODE"}`} />

            {/* Background Image with Overlay */}
            <div
                className="absolute inset-0 z-0 bg-cover bg-center bg-no-repeat transform scale-105"
                style={{ backgroundImage: "url('/images/login-bg.jpg')" }}
            >
                <div className="absolute inset-0 bg-gradient-to-br from-blue-900/40 via-slate-900/20 to-indigo-900/40 backdrop-blur-[2px]"></div>
            </div>

            {/* Glass Card */}
            <div className="relative z-10 w-full max-w-md px-4 perspective-1000">
                <div className="bg-white/80 backdrop-blur-2xl border border-white/40 shadow-[0_8px_32px_0_rgba(31,38,135,0.37)] rounded-3xl p-8 md:p-10 animate-in fade-in zoom-in duration-500">
                    {/* Header */}
                    <div className="text-center mb-6 space-y-2">
                        <div className="flex justify-center items-center mb-3">
                            <img
                                src={tenant?.logo || "/images/Proagro2.png"}
                                alt={tenant?.name || "Logo"}
                                className="h-14 w-auto object-contain"
                                onError={(e) => {
                                    e.currentTarget.src = "/images/logovecode.png";
                                }}
                            />
                        </div>
                        <h2 className="text-2xl font-black text-slate-800 tracking-tight">
                            Nueva <span className="text-blue-600">Contraseña</span>
                        </h2>
                        <p className="text-slate-600 font-medium text-xs">
                            Ingresa el código de 6 dígitos enviado a tu correo y define tu nueva contraseña.
                        </p>
                    </div>

                    {status && (
                        <div className="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold text-center">
                            {status}
                        </div>
                    )}

                    <form onSubmit={submit} className="space-y-4">
                        <div className="space-y-1.5">
                            <label htmlFor="email" className="block text-xs font-bold uppercase tracking-widest text-slate-500 ml-1">
                                Correo Electrónico
                            </label>
                            <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <Mail className="h-4 w-4 text-slate-400" />
                                </div>
                                <TextInput
                                    id="email"
                                    type="email"
                                    name="email"
                                    value={data.email}
                                    className="block w-full pl-11 pr-4 py-2.5 bg-white/50 border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 font-semibold text-slate-700 text-sm"
                                    autoComplete="username"
                                    onChange={(e) => setData("email", e.target.value)}
                                />
                            </div>
                            <InputError message={errors.email} className="text-xs font-semibold ml-1" />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="code" className="block text-xs font-bold uppercase tracking-widest text-slate-500 ml-1">
                                Código de 6 dígitos
                            </label>
                            <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <KeyRound className="h-4 w-4 text-slate-400" />
                                </div>
                                <TextInput
                                    id="code"
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={6}
                                    name="code"
                                    value={data.code}
                                    placeholder="000000"
                                    className="block w-full pl-11 pr-4 py-2.5 bg-white/50 border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 tracking-[0.4em] text-center font-black text-slate-800 text-base"
                                    isFocused={true}
                                    onChange={(e) => setData("code", e.target.value.replace(/\D/g, "").slice(0, 6))}
                                />
                            </div>
                            <InputError message={errors.code} className="text-xs font-semibold ml-1" />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="password" className="block text-xs font-bold uppercase tracking-widest text-slate-500 ml-1">
                                Nueva Contraseña
                            </label>
                            <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <Lock className="h-4 w-4 text-slate-400" />
                                </div>
                                <TextInput
                                    id="password"
                                    type="password"
                                    name="password"
                                    value={data.password}
                                    placeholder="••••••••"
                                    className="block w-full pl-11 pr-4 py-2.5 bg-white/50 border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 font-semibold text-slate-700 text-sm"
                                    autoComplete="new-password"
                                    onChange={(e) => setData("password", e.target.value)}
                                />
                            </div>
                            <InputError message={errors.password} className="text-xs font-semibold ml-1" />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="password_confirmation" className="block text-xs font-bold uppercase tracking-widest text-slate-500 ml-1">
                                Confirmar Contraseña
                            </label>
                            <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <Lock className="h-4 w-4 text-slate-400" />
                                </div>
                                <TextInput
                                    id="password_confirmation"
                                    type="password"
                                    name="password_confirmation"
                                    value={data.password_confirmation}
                                    placeholder="••••••••"
                                    className="block w-full pl-11 pr-4 py-2.5 bg-white/50 border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 font-semibold text-slate-700 text-sm"
                                    autoComplete="new-password"
                                    onChange={(e) => setData("password_confirmation", e.target.value)}
                                />
                            </div>
                            <InputError message={errors.password_confirmation} className="text-xs font-semibold ml-1" />
                        </div>

                        <div className="pt-2 space-y-3">
                            <button
                                type="submit"
                                disabled={processing}
                                className="group w-full flex justify-center items-center gap-2 py-3.5 px-4 border border-transparent rounded-xl shadow-lg shadow-blue-500/30 text-sm font-bold text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-all transform hover:-translate-y-0.5 active:translate-y-0 cursor-pointer"
                            >
                                {processing ? (
                                    <>
                                        <Loader2 className="w-5 h-5 animate-spin" />
                                        Actualizando...
                                    </>
                                ) : (
                                    <>
                                        Cambiar Contraseña
                                        <ArrowRight className="w-5 h-5 group-hover:translate-x-1 transition-transform" />
                                    </>
                                )}
                            </button>

                            <div className="text-center">
                                <Link
                                    href={route("password.request")}
                                    className="inline-flex items-center gap-1.5 text-xs font-bold text-slate-600 hover:text-blue-600 transition-colors"
                                >
                                    <ArrowLeft className="w-3.5 h-3.5" />
                                    Solicitar otro código
                                </Link>
                            </div>
                        </div>
                    </form>

                    {/* Footer */}
                    <div className="mt-6 text-center text-xs text-slate-400 font-medium">
                        <p>{tenant?.copyright_text || `© ${new Date().getFullYear()} VECODE. Todos los derechos reservados.`}</p>
                        <div className="mt-1.5 flex justify-center gap-2 opacity-60">
                            <Anchor className="w-3 h-3" />
                            <span>Sistema Integral de Ventas y Control de Despacho Pro-Agroindustria</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
