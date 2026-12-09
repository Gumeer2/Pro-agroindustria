import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link, router } from "@inertiajs/react";
import {
    Monitor,
    Smartphone,
    Tablet,
    Wifi,
    Search,
    Trash2,
    RefreshCw,
    ArrowLeft,
    Globe,
    Clock,
    User as UserIcon,
    Ban,
    ShieldCheck,
    Power,
} from "lucide-react";
import { useState, useEffect } from "react";
import Swal from "sweetalert2";

function useDebounce(value: string, delay: number) {
    const [debouncedValue, setDebouncedValue] = useState(value);
    useEffect(() => {
        const handler = setTimeout(() => setDebouncedValue(value), delay);
        return () => clearTimeout(handler);
    }, [value, delay]);
    return debouncedValue;
}

const getDeviceIcon = (type: string) => {
    if (type === "Mobile") return <Smartphone className="w-5 h-5 text-sky-600" />;
    if (type === "Tablet") return <Tablet className="w-5 h-5 text-violet-600" />;
    return <Monitor className="w-5 h-5 text-indigo-600" />;
};

export default function Index({
    auth,
    devices,
    stats,
    filters,
}: {
    auth: any;
    devices: any;
    stats: { total: number; online: number; banned: number; desktop: number; mobile: number };
    filters: { search?: string };
}) {
    const [searchTerm, setSearchTerm] = useState(filters.search || "");
    const debouncedSearch = useDebounce(searchTerm, 300);

    useEffect(() => {
        const currentSearch = filters.search || "";
        if (debouncedSearch !== currentSearch) {
            router.get(
                route("admin.devices.index"),
                { search: debouncedSearch || undefined },
                { preserveState: true, replace: true }
            );
        }
    }, [debouncedSearch]);

    const handleKillSession = (device: any) => {
        Swal.fire({
            title: "¿Matar conexión?",
            text: `Se cerrará la sesión de ${device.user?.name || device.ip_address || "este dispositivo"} inmediatamente.`,
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#f59e0b",
            cancelButtonColor: "#6b7280",
            confirmButtonText: "Sí, cerrar conexión",
            cancelButtonText: "Cancelar",
            reverseButtons: true,
            customClass: { popup: "rounded-2xl" },
        }).then((result) => {
            if (result.isConfirmed) {
                router.patch(route("admin.devices.kill-session", device.id), {}, {
                    preserveScroll: true,
                    onSuccess: () => {
                        Swal.fire({
                            title: "Conexión cerrada",
                            text: "El dispositivo fue desconectado.",
                            icon: "success",
                            timer: 1800,
                            showConfirmButton: false,
                            customClass: { popup: "rounded-2xl" },
                        });
                    },
                });
            }
        });
    };

    const handleToggleBan = (device: any) => {
        if (device.is_banned) {
            Swal.fire({
                title: "¿Quitar veto al dispositivo?",
                text: `El dispositivo (${device.ip_address || "sin IP"}) podrá volver a acceder al sistema.`,
                icon: "question",
                showCancelButton: true,
                confirmButtonColor: "#10b981",
                cancelButtonColor: "#6b7280",
                confirmButtonText: "Sí, quitar veto",
                cancelButtonText: "Cancelar",
                reverseButtons: true,
                customClass: { popup: "rounded-2xl" },
            }).then((result) => {
                if (result.isConfirmed) {
                    router.patch(route("admin.devices.toggle-ban", device.id), {}, {
                        preserveScroll: true,
                        onSuccess: () => {
                            Swal.fire({
                                title: "Veto removido",
                                text: "El dispositivo ya puede conectarse.",
                                icon: "success",
                                timer: 1800,
                                showConfirmButton: false,
                                customClass: { popup: "rounded-2xl" },
                            });
                        },
                    });
                }
            });
            return;
        }

        Swal.fire({
            title: "¿Vetar dispositivo?",
            text: `Se cerrará su sesión y se bloqueará el acceso de ${device.user?.name || device.ip_address || "este dispositivo"} al sistema.`,
            input: "text",
            inputPlaceholder: "Motivo del veto (opcional)...",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#ef4444",
            cancelButtonColor: "#6b7280",
            confirmButtonText: "Sí, vetar dispositivo",
            cancelButtonText: "Cancelar",
            reverseButtons: true,
            customClass: { popup: "rounded-2xl" },
        }).then((result) => {
            if (result.isConfirmed) {
                router.patch(
                    route("admin.devices.toggle-ban", device.id),
                    { reason: result.value || "" },
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            Swal.fire({
                                title: "Dispositivo vetado",
                                text: "Se bloqueó el acceso de este dispositivo.",
                                icon: "success",
                                timer: 1800,
                                showConfirmButton: false,
                                customClass: { popup: "rounded-2xl" },
                            });
                        },
                    }
                );
            }
        });
    };

    const handleDelete = (device: any) => {
        Swal.fire({
            title: "¿Eliminar registro?",
            text: `Se eliminará el registro del dispositivo (${device.ip_address || "sin IP"}) del historial.`,
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#ef4444",
            cancelButtonColor: "#6b7280",
            confirmButtonText: "Sí, eliminar",
            cancelButtonText: "Cancelar",
            reverseButtons: true,
            customClass: { popup: "rounded-2xl" },
        }).then((result) => {
            if (result.isConfirmed) {
                router.delete(route("admin.devices.destroy", device.id), {
                    preserveScroll: true,
                });
            }
        });
    };

    const handleRefresh = () => {
        router.reload({ only: ["devices", "stats"] });
    };

    return (
        <DashboardLayout user={auth.user} header="Usuarios Conectados">
            <Head title="Usuarios Conectados" />

            <div className="w-full max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <Link
                            href={route("admin.index")}
                            className="inline-flex items-center text-sm text-gray-500 hover:text-indigo-600 mb-2 transition-colors"
                        >
                            <ArrowLeft className="w-4 h-4 mr-1" />
                            Volver a Administración
                        </Link>
                        <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2.5">
                            <Monitor className="w-7 h-7 text-indigo-600" />
                            Usuarios y Dispositivos Conectados
                        </h1>
                        <p className="text-sm text-gray-500 mt-1">
                            Supervisa dispositivos conectados, cierra sesiones sospechosas o veta dispositivos.
                        </p>
                    </div>

                    <button
                        onClick={handleRefresh}
                        className="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm font-semibold text-gray-700 hover:bg-gray-50 shadow-sm transition-all self-start sm:self-auto"
                    >
                        <RefreshCw className="w-4 h-4 text-indigo-600" />
                        Actualizar
                    </button>
                </div>

                {/* Stats */}
                <div className="grid grid-cols-2 lg:grid-cols-5 gap-4">
                    <div className="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                En Línea (5 min)
                            </span>
                            <Wifi className="w-5 h-5 text-emerald-500" />
                        </div>
                        <p className="text-2xl font-bold text-emerald-600 mt-2">{stats.online}</p>
                    </div>

                    <div className="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Vetados
                            </span>
                            <Ban className="w-5 h-5 text-red-500" />
                        </div>
                        <p className="text-2xl font-bold text-red-600 mt-2">{stats.banned}</p>
                    </div>

                    <div className="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Total Registrados
                            </span>
                            <Globe className="w-5 h-5 text-indigo-500" />
                        </div>
                        <p className="text-2xl font-bold text-gray-900 mt-2">{stats.total}</p>
                    </div>

                    <div className="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Escritorio (PC)
                            </span>
                            <Monitor className="w-5 h-5 text-blue-500" />
                        </div>
                        <p className="text-2xl font-bold text-gray-900 mt-2">{stats.desktop}</p>
                    </div>

                    <div className="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Móvil / Tablet
                            </span>
                            <Smartphone className="w-5 h-5 text-sky-500" />
                        </div>
                        <p className="text-2xl font-bold text-gray-900 mt-2">{stats.mobile}</p>
                    </div>
                </div>

                {/* Search */}
                <div className="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
                    <div className="relative max-w-lg">
                        <Search className="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                        <input
                            type="text"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                            placeholder="Buscar por usuario, IP, sistema operativo, navegador..."
                            className="w-full pl-10 pr-4 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                        />
                    </div>
                </div>

                {/* Table */}
                <div className="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                    <div className="overflow-x-auto min-h-[420px]">
                        <table className="min-w-full divide-y divide-gray-100">
                            <thead className="bg-gray-50/80">
                                <tr>
                                    <th className="px-5 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Estado
                                    </th>
                                    <th className="px-5 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Usuario
                                    </th>
                                    <th className="px-5 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Dispositivo / SO
                                    </th>
                                    <th className="px-5 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Navegador
                                    </th>
                                    <th className="px-5 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        IP / Última Ruta
                                    </th>
                                    <th className="px-5 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Última Conexión
                                    </th>
                                    <th className="px-5 py-3.5 text-right text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 bg-white">
                                {devices.data.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="px-6 py-12 text-center text-sm text-gray-500">
                                            No hay dispositivos registrados todavía.
                                        </td>
                                    </tr>
                                ) : (
                                    devices.data.map((device: any) => (
                                        <tr
                                            key={device.id}
                                            className={`transition-colors ${
                                                device.is_banned
                                                    ? "bg-red-50/40 hover:bg-red-50/70"
                                                    : "hover:bg-gray-50/70"
                                            }`}
                                        >
                                            <td className="px-5 py-4 whitespace-nowrap">
                                                {device.is_banned ? (
                                                    <div>
                                                        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700 border border-red-200">
                                                            <Ban className="w-3.5 h-3.5" />
                                                            Vetado
                                                        </span>
                                                        {device.ban_reason && (
                                                            <div
                                                                className="text-[11px] text-red-600 mt-1 max-w-[160px] truncate"
                                                                title={device.ban_reason}
                                                            >
                                                                {device.ban_reason}
                                                            </div>
                                                        )}
                                                    </div>
                                                ) : device.is_online ? (
                                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                        <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
                                                        En línea
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600 border border-gray-200">
                                                        <span className="w-2 h-2 rounded-full bg-gray-400" />
                                                        Desconectado
                                                    </span>
                                                )}
                                            </td>

                                            <td className="px-5 py-4 whitespace-nowrap">
                                                {device.user ? (
                                                    <div>
                                                        <div className="text-sm font-semibold text-gray-900 flex items-center gap-1.5">
                                                            {device.user.name}
                                                            {device.is_current && (
                                                                <span className="px-1.5 py-0.5 text-[10px] font-bold rounded bg-indigo-100 text-indigo-700">
                                                                    Este equipo
                                                                </span>
                                                            )}
                                                        </div>
                                                        <div className="text-xs text-gray-500">
                                                            {device.user.email}
                                                        </div>
                                                        {device.user.roles?.length > 0 && (
                                                            <div className="flex flex-wrap gap-1 mt-1">
                                                                {device.user.roles.map((r: string) => (
                                                                    <span
                                                                        key={r}
                                                                        className="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-indigo-50 text-indigo-700"
                                                                    >
                                                                        {r}
                                                                    </span>
                                                                ))}
                                                            </div>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1.5 text-xs text-gray-400 italic">
                                                        <UserIcon className="w-3.5 h-3.5" />
                                                        Sin sesión iniciada
                                                    </span>
                                                )}
                                            </td>

                                            <td className="px-5 py-4 whitespace-nowrap">
                                                <div className="flex items-center gap-2.5">
                                                    <div className="p-2 rounded-lg bg-gray-50 border border-gray-100">
                                                        {getDeviceIcon(device.device_type)}
                                                    </div>
                                                    <div>
                                                        <div className="text-sm font-semibold text-gray-900">
                                                            {device.device_type}
                                                        </div>
                                                        <div className="text-xs text-gray-500">
                                                            {device.os || "Desconocido"}
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>

                                            <td className="px-5 py-4 whitespace-nowrap text-sm text-gray-700 font-medium">
                                                {device.browser || "Desconocido"}
                                            </td>

                                            <td className="px-5 py-4 whitespace-nowrap">
                                                <div className="text-sm font-mono text-gray-900">
                                                    {device.ip_address || "N/A"}
                                                </div>
                                                <div className="text-xs text-gray-400 truncate max-w-[200px]">
                                                    {device.last_url || "/"}
                                                </div>
                                            </td>

                                            <td className="px-5 py-4 whitespace-nowrap">
                                                <div className="text-sm text-gray-800 flex items-center gap-1.5">
                                                    <Clock className="w-3.5 h-3.5 text-gray-400" />
                                                    {device.last_seen_at || "N/A"}
                                                </div>
                                                {device.last_seen_human && (
                                                    <div className="text-xs text-gray-400 mt-0.5">
                                                        {device.last_seen_human}
                                                    </div>
                                                )}
                                            </td>

                                            <td className="px-5 py-4 whitespace-nowrap text-right">
                                                <div className="inline-flex items-center gap-1">
                                                    {!device.is_current && (
                                                        <>
                                                            <button
                                                                onClick={() => handleKillSession(device)}
                                                                className="p-2 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors"
                                                                title="Matar conexión (cerrar sesión)"
                                                            >
                                                                <Power className="w-4 h-4" />
                                                            </button>

                                                            <button
                                                                onClick={() => handleToggleBan(device)}
                                                                className={`p-2 rounded-lg transition-colors ${
                                                                    device.is_banned
                                                                        ? "text-emerald-600 hover:bg-emerald-50"
                                                                        : "text-red-600 hover:bg-red-50"
                                                                }`}
                                                                title={
                                                                    device.is_banned
                                                                        ? "Quitar veto al dispositivo"
                                                                        : "Vetar dispositivo"
                                                                }
                                                            >
                                                                {device.is_banned ? (
                                                                    <ShieldCheck className="w-4 h-4" />
                                                                ) : (
                                                                    <Ban className="w-4 h-4" />
                                                                )}
                                                            </button>
                                                        </>
                                                    )}

                                                    <button
                                                        onClick={() => handleDelete(device)}
                                                        className="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                                                        title="Eliminar registro"
                                                    >
                                                        <Trash2 className="w-4 h-4" />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {devices.total > 0 && (
                        <div className="px-6 py-4 border-t border-gray-200 bg-gray-50 md:flex md:items-center md:justify-between">
                            <div className="text-sm text-gray-500 mb-4 md:mb-0">
                                Mostrando <span className="font-medium">{devices.from || 0}</span> a{" "}
                                <span className="font-medium">{devices.to || 0}</span> de{" "}
                                <span className="font-medium">{devices.total}</span> resultados
                            </div>
                            <div className="flex flex-wrap justify-center gap-1">
                                {(devices.links || []).map((link: any, key: number) => {
                                    let label = String(link.label || "");
                                    if (
                                        label.includes("&laquo;") ||
                                        label.toLowerCase().includes("anterior") ||
                                        label.toLowerCase().includes("previous")
                                    ) {
                                        label = "Anterior";
                                    } else if (
                                        label.includes("&raquo;") ||
                                        label.toLowerCase().includes("siguiente") ||
                                        label.toLowerCase().includes("next")
                                    ) {
                                        label = "Siguiente";
                                    }

                                    return link.url ? (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() =>
                                                router.visit(link.url, {
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                })
                                            }
                                            className={`px-3 py-1 rounded-md text-sm font-medium transition-colors cursor-pointer ${
                                                link.active
                                                    ? "bg-indigo-600 text-white shadow-sm font-bold"
                                                    : "bg-white text-gray-700 border border-gray-300 hover:bg-gray-50"
                                            }`}
                                            dangerouslySetInnerHTML={{ __html: label }}
                                        />
                                    ) : (
                                        <span
                                            key={key}
                                            className="px-3 py-1 rounded-md text-sm font-medium bg-gray-100 text-gray-400 border border-gray-200 cursor-not-allowed"
                                            dangerouslySetInnerHTML={{ __html: label }}
                                        />
                                    );
                                })}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </DashboardLayout>
    );
}
