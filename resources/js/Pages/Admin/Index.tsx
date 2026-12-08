import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link } from "@inertiajs/react";
import { Users, Monitor, ArrowRight } from "lucide-react";

export default function Index({ auth }: { auth: any }) {
    const cards = [
        {
            title: "Alta de Usuarios",
            description:
                "Crea, edita, administra roles y controla el acceso o bloqueo del personal en el sistema.",
            href: route("admin.users.index"),
            icon: Users,
            accentBg: "bg-indigo-50",
            accentText: "text-indigo-600",
            borderHover: "hover:border-indigo-300",
            buttonText: "Ir a Alta de Usuarios",
        },
        {
            title: "Usuarios Conectados",
            description:
                "Consulta el historial y estado en línea de los dispositivos, navegadores e IPs conectados al sistema.",
            href: route("admin.devices.index"),
            icon: Monitor,
            accentBg: "bg-sky-50",
            accentText: "text-sky-600",
            borderHover: "hover:border-sky-300",
            buttonText: "Ver Usuarios Conectados",
        },
    ];

    return (
        <DashboardLayout user={auth.user} header="Administración">
            <Head title="Administración" />

            <div className="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                    {cards.map((card) => {
                        const Icon = card.icon;
                        return (
                            <Link
                                key={card.title}
                                href={card.href}
                                className={`group bg-white rounded-3xl p-7 border border-slate-200 shadow-sm hover:shadow-lg ${card.borderHover} transition-all duration-200 flex flex-col justify-between`}
                            >
                                <div>
                                    <div
                                        className={`w-14 h-14 rounded-2xl ${card.accentBg} flex items-center justify-center mb-5 group-hover:scale-105 transition-transform`}
                                    >
                                        <Icon className={`w-7 h-7 ${card.accentText}`} />
                                    </div>
                                    <h2 className="text-xl font-bold text-slate-900">
                                        {card.title}
                                    </h2>
                                    <p className="text-sm text-slate-500 mt-2 leading-relaxed">
                                        {card.description}
                                    </p>
                                </div>

                                <div
                                    className={`mt-6 inline-flex items-center gap-2 text-sm font-bold ${card.accentText}`}
                                >
                                    <span>{card.buttonText}</span>
                                    <ArrowRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
                                </div>
                            </Link>
                        );
                    })}
                </div>
            </div>
        </DashboardLayout>
    );
}
