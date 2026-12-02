import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link, router } from "@inertiajs/react";
import { useState, useEffect, useMemo } from "react";
import {
    ArrowLeft,
    ArrowLeftRight,
    Search,
    CheckCircle2,
    AlertTriangle,
    Package,
    Truck,
    Loader2,
    Scale,
} from "lucide-react";
import Swal from "sweetalert2";
import axios from "axios";

interface SourceOrder {
    id: string;
    folio: string;
    client_name: string;
    operator_name: string;
    plates: string;
    product: string;
    base_product: string;
    bag_size: string;
    bag_type: string;
    sacks_count: string;
    programmed_tons: number;
    samples_count: number;
    sampling_avg: number | null;
    has_pending_ticket: boolean;
    has_completed_ticket: boolean;
    scale_state_label: string;
    created_at: string;
}

interface CandidateOrder {
    id: string;
    folio: string;
    client_name: string;
    operator_name: string;
    plates: string;
    product: string;
    base_product: string;
    bag_size: string;
    bag_type: string;
    sacks_count: string;
    programmed_tons: number;
    has_pending_ticket: boolean;
    scale_state_label: string;
    created_at: string;
}

export default function Transpaleo({
    auth,
    sourceOrders = [],
    scaleId = 1,
    flash,
}: {
    auth: any;
    sourceOrders: SourceOrder[];
    scaleId: number;
    flash?: any;
}) {
    const [sourceSearch, setSourceSearch] = useState("");
    const [destSearch, setDestSearch] = useState("");
    const [selectedSource, setSelectedSource] = useState<SourceOrder | null>(null);
    const [candidates, setCandidates] = useState<CandidateOrder[]>([]);
    const [loadingCandidates, setLoadingCandidates] = useState(false);
    const [selectedDest, setSelectedDest] = useState<CandidateOrder | null>(null);
    const [submitting, setSubmitting] = useState(false);

    useEffect(() => {
        if (flash?.success) {
            Swal.fire({
                icon: "success",
                title: "Transpaleo Completado",
                text: flash.success,
                confirmButtonColor: "#4f46e5",
            });
            setSelectedSource(null);
            setSelectedDest(null);
            setCandidates([]);
        }
        if (flash?.error) {
            Swal.fire({
                icon: "error",
                title: "Operación Bloqueada",
                text: flash.error,
                confirmButtonColor: "#4f46e5",
            });
        }
    }, [flash]);

    const filteredSources = useMemo(() => {
        const q = sourceSearch.trim().toLowerCase();
        if (!q) return sourceOrders;
        return sourceOrders.filter(
            (o) =>
                (o.folio || "").toLowerCase().includes(q) ||
                (o.client_name || "").toLowerCase().includes(q) ||
                (o.operator_name || "").toLowerCase().includes(q) ||
                (o.product || "").toLowerCase().includes(q) ||
                (o.plates || "").toLowerCase().includes(q)
        );
    }, [sourceOrders, sourceSearch]);

    const filteredCandidates = useMemo(() => {
        const q = destSearch.trim().toLowerCase();
        if (!q) return candidates;
        return candidates.filter(
            (o) =>
                (o.folio || "").toLowerCase().includes(q) ||
                (o.client_name || "").toLowerCase().includes(q) ||
                (o.operator_name || "").toLowerCase().includes(q) ||
                (o.plates || "").toLowerCase().includes(q)
        );
    }, [candidates, destSearch]);

    const handleSelectSource = async (order: SourceOrder) => {
        setSelectedSource(order);
        setSelectedDest(null);
        setDestSearch("");
        setLoadingCandidates(true);
        try {
            const res = await axios.get(route("scale.transpaleo.candidates"), {
                params: { source_id: order.id },
            });
            setCandidates(res.data?.candidates || []);
        } catch (err) {
            setCandidates([]);
            Swal.fire("Error", "No se pudieron cargar las órdenes compatibles.", "error");
        } finally {
            setLoadingCandidates(false);
        }
    };

    const handleConfirmTranspaleo = () => {
        if (!selectedSource || !selectedDest) return;

        const cancelNote = !selectedSource.has_completed_ticket
            ? `<div class="mt-3 p-2.5 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800 text-left">
                <b>Nota:</b> La OE Origen (<b>${selectedSource.folio}</b>) no ha destarado; su ticket activo será <b>cancelado</b> y saldrá de Unidades en Planta.
               </div>`
            : "";

        Swal.fire({
            title: "¿Confirmar Transpaleo de Muestras?",
            html: `
                <div class="text-sm text-gray-700 space-y-2 text-left">
                    <p>Se transferirán <b>${selectedSource.samples_count} muestras</b> de:</p>
                    <div class="p-2 bg-gray-50 rounded border text-xs">
                        <div><b>OE Origen:</b> ${selectedSource.folio} (${selectedSource.operator_name})</div>
                        <div><b>OE Destino:</b> ${selectedDest.folio} (${selectedDest.operator_name})</div>
                        <div class="mt-1 text-gray-500">${selectedSource.product} · ${selectedSource.sacks_count} · Tipo: ${selectedSource.bag_type}</div>
                    </div>
                    ${cancelNote}
                </div>
            `,
            icon: "question",
            showCancelButton: true,
            confirmButtonColor: "#d97706",
            cancelButtonColor: "#6b7280",
            confirmButtonText: "Sí, realizar Transpaleo",
            cancelButtonText: "Cancelar",
        }).then((result) => {
            if (result.isConfirmed) {
                setSubmitting(true);
                router.post(
                    route("scale.transpaleo.store"),
                    {
                        source_order_id: selectedSource.id,
                        destination_order_id: selectedDest.id,
                        scale_id: scaleId,
                    },
                    {
                        onFinish: () => setSubmitting(false),
                    }
                );
            }
        });
    };

    return (
        <DashboardLayout user={auth.user} header="Báscula - Transpaleo (Solo Envasado)">
            <Head title="Transpaleo - Báscula" />

            <div className="max-w-7xl mx-auto py-6 px-4 space-y-6">
                {/* Top bar */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div className="flex items-center gap-3">
                        <Link
                            href={route("scale.index", { scale_id: scaleId })}
                            className="p-2 rounded-xl bg-white border border-gray-200 text-gray-600 hover:bg-gray-50 transition"
                        >
                            <ArrowLeft className="w-5 h-5" />
                        </Link>
                        <div>
                            <h1 className="text-xl font-bold text-gray-900 flex items-center gap-2">
                                <ArrowLeftRight className="w-5 h-5 text-amber-600" />
                                Transpaleo de Muestras (Envasado)
                            </h1>
                        </div>
                    </div>
                </div>

                {/* Two-column selection */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {/* Column 1: OE Origen */}
                    <div className="bg-white rounded-2xl border border-gray-200 shadow-sm flex flex-col overflow-hidden">
                        <div className="p-4 border-b border-gray-100 bg-gray-50/70 space-y-3">
                            <div className="flex items-center justify-between">
                                <h2 className="font-bold text-gray-800 text-sm flex items-center gap-2">
                                    <span className="w-6 h-6 rounded-full bg-amber-100 text-amber-700 text-xs font-bold flex items-center justify-center">
                                        1
                                    </span>
                                    Seleccionar OE Origen (con muestras completas)
                                </h2>
                                <span className="text-xs font-semibold text-gray-500">
                                    {filteredSources.length} disponibles
                                </span>
                            </div>
                            <div className="relative">
                                <Search className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={sourceSearch}
                                    onChange={(e) => setSourceSearch(e.target.value)}
                                    placeholder="Buscar por folio, cliente, operador, placas o producto..."
                                    className="w-full pl-9 pr-3 py-2 text-xs border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                                />
                            </div>
                        </div>

                        <div className="divide-y divide-gray-100 max-h-[440px] overflow-y-auto">
                            {filteredSources.length === 0 ? (
                                <div className="p-8 text-center text-xs text-gray-400">
                                    No hay órdenes Envasado con muestreo completo disponibles para transpaleo.
                                </div>
                            ) : (
                                filteredSources.map((order) => {
                                    const isSelected = selectedSource?.id === order.id;
                                    return (
                                        <button
                                            key={order.id}
                                            type="button"
                                            onClick={() => handleSelectSource(order)}
                                            className={`w-full text-left p-4 transition hover:bg-amber-50/40 ${
                                                isSelected ? "bg-amber-50 border-l-4 border-amber-500" : ""
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-bold text-gray-900 text-sm">
                                                    {order.folio}
                                                </span>
                                                <span
                                                    className={`text-[10px] font-bold px-2 py-0.5 rounded-full ${
                                                        order.has_completed_ticket
                                                            ? "bg-emerald-100 text-emerald-700"
                                                            : "bg-amber-100 text-amber-700"
                                                    }`}
                                                >
                                                    {order.scale_state_label}
                                                </span>
                                            </div>
                                            <div className="text-xs text-gray-700 font-medium mt-1">
                                                {order.product}
                                            </div>
                                            <div className="text-[11px] text-gray-500 mt-1 flex flex-wrap gap-x-3 gap-y-0.5">
                                                <span>Cliente: <b>{order.client_name}</b></span>
                                                <span>Op: <b>{order.operator_name}</b></span>
                                            </div>
                                            <div className="mt-2 flex flex-wrap gap-1.5">
                                                <span className="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-semibold">
                                                    Sacos: {order.sacks_count}
                                                </span>
                                                <span className="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-semibold">
                                                    Tamaño: {order.bag_size}
                                                </span>
                                                <span className="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-semibold">
                                                    Tipo: {order.bag_type}
                                                </span>
                                                <span className="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                                                    {order.samples_count} muestras
                                                </span>
                                            </div>
                                        </button>
                                    );
                                })
                            )}
                        </div>
                    </div>

                    {/* Column 2: OE Destino */}
                    <div className="bg-white rounded-2xl border border-gray-200 shadow-sm flex flex-col overflow-hidden">
                        <div className="p-4 border-b border-gray-100 bg-gray-50/70 space-y-3">
                            <div className="flex items-center justify-between">
                                <h2 className="font-bold text-gray-800 text-sm flex items-center gap-2">
                                    <span className="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 text-xs font-bold flex items-center justify-center">
                                        2
                                    </span>
                                    Seleccionar OE Destino compatible
                                </h2>
                                {selectedSource && (
                                    <span className="text-xs font-semibold text-gray-500">
                                        {filteredCandidates.length} compatibles
                                    </span>
                                )}
                            </div>
                            <div className="relative">
                                <Search className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={destSearch}
                                    onChange={(e) => setDestSearch(e.target.value)}
                                    disabled={!selectedSource}
                                    placeholder="Buscar destino por folio, cliente, operador o placas..."
                                    className="w-full pl-9 pr-3 py-2 text-xs border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 disabled:bg-gray-100"
                                />
                            </div>
                        </div>

                        <div className="divide-y divide-gray-100 max-h-[440px] overflow-y-auto">
                            {!selectedSource ? (
                                <div className="p-10 text-center text-xs text-gray-400">
                                    Selecciona primero una <b>OE Origen</b> en el panel izquierdo para ver las órdenes destino compatibles.
                                </div>
                            ) : loadingCandidates ? (
                                <div className="p-10 flex flex-col items-center justify-center gap-2 text-xs text-gray-500">
                                    <Loader2 className="w-5 h-5 animate-spin text-indigo-600" />
                                    Buscando órdenes compatibles...
                                </div>
                            ) : filteredCandidates.length === 0 ? (
                                <div className="p-8 text-center text-xs text-gray-500 space-y-1">
                                    <AlertTriangle className="w-6 h-6 text-amber-500 mx-auto mb-2" />
                                    <p className="font-semibold text-gray-700">No hay órdenes destino compatibles</p>
                                    <p className="text-gray-400">
                                        Debe existir otra OE Envasado sin muestras ni destare con exactamente el mismo producto ({selectedSource.base_product}), cantidad de sacos ({selectedSource.sacks_count}), tamaño ({selectedSource.bag_size}) y tipo de saco ({selectedSource.bag_type}).
                                    </p>
                                </div>
                            ) : (
                                filteredCandidates.map((cand) => {
                                    const isSelected = selectedDest?.id === cand.id;
                                    return (
                                        <button
                                            key={cand.id}
                                            type="button"
                                            onClick={() => setSelectedDest(cand)}
                                            className={`w-full text-left p-4 transition hover:bg-indigo-50/40 ${
                                                isSelected ? "bg-indigo-50 border-l-4 border-indigo-600" : ""
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-bold text-gray-900 text-sm">
                                                    {cand.folio}
                                                </span>
                                                <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">
                                                    {cand.scale_state_label}
                                                </span>
                                            </div>
                                            <div className="text-xs text-gray-700 font-medium mt-1">
                                                {cand.product}
                                            </div>
                                            <div className="text-[11px] text-gray-500 mt-1 flex flex-wrap gap-x-3 gap-y-0.5">
                                                <span>Cliente: <b>{cand.client_name}</b></span>
                                                <span>Op: <b>{cand.operator_name}</b></span>
                                                {cand.plates && <span>Placas: <b>{cand.plates}</b></span>}
                                            </div>
                                            <div className="mt-2 flex flex-wrap gap-1.5">
                                                <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">
                                                    ✓ {cand.sacks_count}
                                                </span>
                                                <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">
                                                    ✓ {cand.bag_size}
                                                </span>
                                                <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">
                                                    ✓ {cand.bag_type}
                                                </span>
                                            </div>
                                        </button>
                                    );
                                })
                            )}
                        </div>
                    </div>
                </div>

                {/* Confirmation bar */}
                {selectedSource && selectedDest && (
                    <div className="bg-white rounded-2xl border-2 border-amber-300 shadow-md p-5 flex flex-col md:flex-row items-center justify-between gap-4">
                        <div className="flex items-center gap-4 text-xs">
                            <div className="p-3 rounded-xl bg-amber-50 border border-amber-200">
                                <div className="text-[10px] uppercase font-bold text-amber-700">OE Origen</div>
                                <div className="font-bold text-gray-900 text-sm">{selectedSource.folio}</div>
                                <div className="text-gray-500">{selectedSource.samples_count} muestras</div>
                            </div>
                            <ArrowLeftRight className="w-5 h-5 text-amber-600 shrink-0" />
                            <div className="p-3 rounded-xl bg-indigo-50 border border-indigo-200">
                                <div className="text-[10px] uppercase font-bold text-indigo-700">OE Destino</div>
                                <div className="font-bold text-gray-900 text-sm">{selectedDest.folio}</div>
                                <div className="text-gray-500">{selectedDest.scale_state_label}</div>
                            </div>
                        </div>

                        <button
                            type="button"
                            disabled={submitting}
                            onClick={handleConfirmTranspaleo}
                            className="w-full md:w-auto px-6 py-3 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-sm shadow-sm transition flex items-center justify-center gap-2 disabled:opacity-50 cursor-pointer"
                        >
                            {submitting ? (
                                <Loader2 className="w-4 h-4 animate-spin" />
                            ) : (
                                <CheckCircle2 className="w-4 h-4" />
                            )}
                            Confirmar Transpaleo
                        </button>
                    </div>
                )}
            </div>
        </DashboardLayout>
    );
}
