import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link } from "@inertiajs/react";
import { useState, useEffect, useRef, useMemo, Fragment } from "react";
import {
    ArrowLeft,
    Camera,
    Check,
    CheckCircle2,
    ChevronsUpDown,
    Clock,
    FileText,
    MoreHorizontal,
    Package,
    Pause,
    Pencil,
    Plus,
    Printer,
    QrCode,
    Search,
    Settings,
    Trash2,
    Truck,
    User,
    UserRound,
    Warehouse,
    X,
    Layers,
    Scale,
    Sliders,
    FileSpreadsheet,
    Lock,
    Unlock,
    AlertTriangle,
    ChevronDown,
    ChevronUp,
    UserCheck,
    RotateCcw,
    ShieldAlert,
    Info,
} from "lucide-react";
import axios from "axios";
import Swal from "sweetalert2";
import { Dialog, Menu, Transition } from "@headlessui/react";
import LoadingAssistantDropdown from "@/Components/LoadingAssistantDropdown";
import SquadLeaderDropdown from "@/Components/SquadLeaderDropdown";
import VerifierDropdown from "@/Components/VerifierDropdown";
import QrScannerModal from "@/Components/QrScannerModal";
import EnsacadoraSamplingModal from "@/Components/EnsacadoraSamplingModal";
import ShipmentDocumentsPrintModal from "@/Components/ShipmentDocumentsPrintModal";
import StowagePlanModal from "@/Components/StowagePlanModal";
import TolvaAssistantManager from "@/Components/TolvaAssistantManager";

interface Lot {
    id: number;
    folio: string;
    plant_origin?: string;
    warehouse?: string;
    cubicle?: string;
}

interface Assistant {
    id: number;
    name: string;
}

interface HistoryItem {
    id: string;
    history_id?: number;
    shipment_order_id?: string;
    lot_id: number | string | null;
    warehouse?: string;
    cubicle?: string;
    lot_folio?: string;
    folio: string;
    order_number?: string;
    operator: string;
    squad_leader: string;
    product: string;
    presentation?: string;
    sacks_count?: string | number | null;
    programmed_tons?: string | number | null;
    programmed_weight?: string | number | null;
    plates: string;
    started_at: string | null;
    finished_at: string | null;
    status: string;
    stowage_count?: number | null;
    samples?: any[];
    target_samples_count?: number;
    sampling_completed_at?: string | null;
    sampling_status?: string | null;
    sampling_avg?: number | null;
    stowage_plan?: any;
    stowage_plan_status?: string | null;
    stowage_plan_saved_at?: string | null;
    stowage_plan_saved_by?: number | string | null;
    vobo_status?: string | null;
    vobo_by?: string | null;
    vobo_at?: string | null;
    sampling_release_status?: string | null;
    released_by?: string | null;
    released_at?: string | null;
    loading_assistant?: string | null;
    is_sampling_blocked?: boolean;
    sampling_unlock_count?: number;
    second_lot_status?: string | null;
    second_lot_assigned?: boolean;
    split_lot_round?: number | null;
    first_ticket_net_tons?: number | null;
    first_ticket_number?: string | null;
    first_lot_folio?: string | null;
    first_warehouse?: string | null;
    second_ticket_net_tons?: number | null;
    second_ticket_number?: string | null;
    second_lot_folio?: string | null;
    second_warehouse?: string | null;
    third_lot_folio?: string | null;
    third_warehouse?: string | null;
    remaining_programmed_tons?: number | null;
    transpaleo_from_order_id?: string | null;
    transpaleo_from_folio?: string | null;
    transpaleo_at?: string | null;
}

interface Props {
    auth: any;
    is_estibadores_module?: boolean;
    context_module?: string;
    lots: Lot[];
    squad_leaders: string[];
    assistants: Assistant[];
    verifiers?: Assistant[];
    initial_history: HistoryItem[];
    initial_incidents?: any[];
    warehouse_bagging_machines?: any[];
    packaging_equipments?: any[];
}

function normalizeWarehouseNumber(w?: string | null): number | null {
    if (!w) return null;
    const match = w.match(/\d+/);
    return match ? parseInt(match[0], 10) : null;
}

function normalizeCubicleNumber(c?: string | null): number | null {
    if (!c) return null;
    const match = c.match(/\d+/);
    return match ? parseInt(match[0], 10) : null;
}

const WarehouseModal = ({
    isOpen,
    onClose,
    currentWarehouse,
    currentCubicle,
    onSelect,
}: {
    isOpen: boolean;
    onClose: () => void;
    currentWarehouse: number;
    currentCubicle: number | null;
    onSelect: (warehouseId: number, cubicleId: number | null) => void;
}) => {
    const [selectedWh, setSelectedWh] = useState<number>(currentWarehouse);
    const [selectedCub, setSelectedCub] = useState<number | null>(currentCubicle);

    useEffect(() => {
        if (isOpen) {
            setSelectedWh(currentWarehouse);
            setSelectedCub(currentCubicle);
        }
    }, [isOpen, currentWarehouse, currentCubicle]);

    if (!isOpen) return null;

    return (
        <div className="fixed inset-0 bg-black/60 backdrop-blur-sm z-[9999] flex items-center justify-center p-4">
            <div className="bg-white rounded-3xl w-full max-w-md overflow-hidden shadow-2xl animate-fade-in">
                <div className="bg-gradient-to-br from-indigo-600 to-indigo-800 p-8 text-white relative">
                    <button
                        onClick={onClose}
                        className="absolute top-4 right-4 p-2 hover:bg-white/20 rounded-full transition-colors"
                    >
                        <X className="w-6 h-6" />
                    </button>
                    <div className="flex items-center gap-3 mb-2">
                        <div className="p-3 bg-white/20 rounded-2xl backdrop-blur-md">
                            <Warehouse className="w-8 h-8" />
                        </div>
                        <div>
                            <h3 className="text-2xl font-black">Seleccionar Almacén</h3>
                            <p className="text-indigo-100 text-sm font-medium">
                                Almacén de trabajo activo
                            </p>
                        </div>
                    </div>
                </div>

                <div className="p-6 max-h-[75vh] overflow-y-auto">
                    <div className="space-y-3">
                        {[1, 2, 3, 4, 5].map((id) => {
                            const isSelected = selectedWh === id;
                            return (
                                <div key={id} className="space-y-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSelectedWh(id);
                                            if (id !== 5 && id !== 4) {
                                                onSelect(id, null);
                                                onClose();
                                            }
                                        }}
                                        className={`w-full group relative flex items-center justify-between p-5 rounded-2xl border-2 transition-all duration-200 cursor-pointer ${
                                            isSelected
                                                ? "border-indigo-600 bg-indigo-50/70"
                                                : "border-gray-100 hover:border-indigo-200 hover:bg-gray-50"
                                        }`}
                                    >
                                        <div className="flex items-center gap-4">
                                            <div
                                                className={`p-3.5 rounded-xl font-black text-lg transition-colors ${
                                                    isSelected
                                                        ? "bg-indigo-600 text-white shadow-md shadow-indigo-200"
                                                        : "bg-gray-100 text-gray-500 group-hover:bg-indigo-100 group-hover:text-indigo-600"
                                                }`}
                                            >
                                                <span>0{id}</span>
                                            </div>
                                            <div className="text-left">
                                                <div className="font-black text-gray-900 text-base">
                                                    ALMACÉN 0{id}
                                                </div>
                                                {(id === 5 || id === 4) && (
                                                    <div className="text-xs text-indigo-600 font-bold">
                                                        {selectedWh === id && selectedCub !== null
                                                            ? `Cubículo 0${selectedCub} seleccionado`
                                                            : "8 cubículos disponibles"}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        {isSelected && id !== 5 && id !== 4 && (
                                            <div className="bg-indigo-600 text-white p-1.5 rounded-full shadow-md shadow-indigo-200">
                                                <CheckCircle2 className="w-5 h-5" />
                                            </div>
                                        )}
                                        {(id === 5 || id === 4) && isSelected && (
                                            <div className="text-xs font-black bg-indigo-100 text-indigo-800 px-2.5 py-1 rounded-lg">
                                                {selectedCub ? `Cub. 0${selectedCub}` : "Todos"}
                                            </div>
                                        )}
                                    </button>

                                    {/* Cubicle Selection for Warehouse 4 and 5 */}
                                    {(id === 5 || id === 4) && isSelected && (
                                        <div className="p-4 bg-indigo-50/70 rounded-2xl border border-indigo-200 animate-fade-in">
                                            <div className="flex items-center justify-between mb-3 px-1">
                                                <span className="text-xs font-black uppercase tracking-wider text-indigo-950">
                                                    Cubículos de Almacén {id}:
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setSelectedCub(null);
                                                        onSelect(id, null);
                                                        onClose();
                                                    }}
                                                    className={`text-xs px-2.5 py-1 rounded-lg font-bold transition-all ${
                                                        selectedCub === null
                                                            ? "bg-indigo-600 text-white shadow-sm"
                                                            : "bg-white text-gray-600 hover:bg-indigo-100 hover:text-indigo-700 border border-gray-200"
                                                    }`}
                                                >
                                                    Ver Todos
                                                </button>
                                            </div>
                                            <div className="grid grid-cols-4 gap-2">
                                                {[1, 2, 3, 4, 5, 6, 7, 8].map((cId) => (
                                                    <button
                                                        key={cId}
                                                        type="button"
                                                        onClick={() => {
                                                            setSelectedCub(cId);
                                                            onSelect(id, cId);
                                                            onClose();
                                                        }}
                                                        className={`py-2 px-1 rounded-xl text-xs font-black border transition-all text-center ${
                                                            selectedCub === cId
                                                                ? "bg-indigo-600 text-white border-indigo-600 shadow-md shadow-indigo-200 scale-105"
                                                                : "bg-white text-gray-700 border-gray-200 hover:border-indigo-300 hover:bg-white/80"
                                                        }`}
                                                    >
                                                        Cub. 0{cId}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>
        </div>
    );
};

function formatDuration(seconds: number): string {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    return [
        h > 0 ? String(h).padStart(2, "0") : null,
        String(m).padStart(2, "0"),
        String(s).padStart(2, "0"),
    ]
        .filter(Boolean)
        .join(":");
}

function formatDateTime(isoString: string | null): string {
    if (!isoString) return "Pendiente";
    const d = new Date(isoString);
    if (isNaN(d.getTime())) return isoString;

    const day = String(d.getDate()).padStart(2, "0");
    const month = String(d.getMonth() + 1).padStart(2, "0");
    const year = String(d.getFullYear()).slice(-2);

    let hours = d.getHours();
    const minutes = String(d.getMinutes()).padStart(2, "0");
    const ampm = hours >= 12 ? "p.m." : "a.m.";
    hours = hours % 12;
    hours = hours ? hours : 12;

    return `${day}/${month}/${year}, ${hours}:${minutes} ${ampm}`;
}

function LiveStopwatch({
    startedAt,
    finishedAt,
    status,
}: {
    startedAt: string | null;
    finishedAt: string | null;
    status?: string;
    isSamplingIncomplete?: boolean;
    samplingCompletedAt?: string | null;
}) {
    const calculateElapsed = () => {
        if (!startedAt) return 0;
        const startMs = new Date(startedAt).getTime();
        if (isNaN(startMs)) return 0;

        if (finishedAt) {
            const endMs = new Date(finishedAt).getTime();
            if (isNaN(endMs)) return 0;
            return Math.max(0, Math.floor((endMs - startMs) / 1000));
        }

        return Math.max(0, Math.floor((Date.now() - startMs) / 1000));
    };

    const [elapsed, setElapsed] = useState(calculateElapsed);

    useEffect(() => {
        setElapsed(calculateElapsed());

        if (!startedAt || finishedAt) {
            return;
        }

        const startMs = new Date(startedAt).getTime();
        const timer = setInterval(() => {
            const diff = Math.max(0, Math.floor((Date.now() - startMs) / 1000));
            setElapsed(diff);
        }, 1000);

        return () => clearInterval(timer);
    }, [startedAt, finishedAt]);

    return (
        <span className="font-mono font-bold text-xs text-indigo-900 tracking-wider">
            {formatDuration(elapsed)}
        </span>
    );
}

const isRowEnvasado = (row: any): boolean => {
    if (!row) return false;
    const sackText = `${row.bag_size || ""} ${row.sacks_count || ""} ${row.presentation || ""} ${row.product || ""} ${row.product_text || ""}`.toUpperCase();
    if (/\b1000\s*KG\b/i.test(sackText)) return false;
    const pres = (row.presentation || "").toString().toUpperCase();
    if (pres.includes("ENVASADO")) return true;
    if (pres.includes("GRANEL")) return false;
    if (row.stowage_plan || row.stowage_plan_status === "completed" || row.stowage_plan_saved_at) return true;
    if (row.stowage_count && parseInt(row.stowage_count, 10) > 0) return true;
    if (row.sacks_count && parseInt(row.sacks_count, 10) > 0) return true;
    const text = `${row.product || row.product_text || ""}`.toUpperCase();
    return text.includes("ENVASADO") || text.includes("SACO") || text.includes("25KG") || text.includes("50KG") || text.includes("25 KG") || text.includes("50 KG");
};

const getTargetSamplesPerEnsacadoraForRow = (row: any): number => {
    if (row?.target_samples_per_ensacadora && Number(row.target_samples_per_ensacadora) > 0) {
        return Math.min(40, Math.max(2, Number(row.target_samples_per_ensacadora)));
    }
    const pt = parseFloat(String(row?.programmed_tons || "0"));
    const pw = parseFloat(String(row?.programmed_weight || "0"));
    const tons = pt > 0 ? pt : (pw > 0 ? (pw > 200 ? pw / 1000 : pw) : 36);
    const m = 2 * Math.ceil(((tons * 40.0) / 36.0) / 2.0);
    return Math.max(2, Math.min(40, m));
};

const getTargetSamplesForRow = (row: any): number => {
    return getTargetSamplesPerEnsacadoraForRow(row) * 2;
};

const getOrderSamplingStatus = (row: HistoryItem): {
    isEnvasado: boolean;
    isCompleted: boolean;
    samplesCount: number;
    targetSamples: number;
    targetPerEnsacadora: number;
    env1Count: number;
    env2Count: number;
    savedAt: string | null;
} => {
    const targetPerEnsacadora = getTargetSamplesPerEnsacadoraForRow(row);
    const targetSamples = targetPerEnsacadora * 2;
    if (!isRowEnvasado(row)) {
        return { isEnvasado: false, isCompleted: true, samplesCount: 0, targetSamples, targetPerEnsacadora, env1Count: 0, env2Count: 0, savedAt: null };
    }

    // La base de datos es la única fuente de verdad (fórmula VECODE: M por ensacadora, M*2 total)
    const dbSamples = Array.isArray(row.samples) ? row.samples : [];
    const dbCount = dbSamples.length;
    const env1Count = dbSamples.filter((s: any) => (s?.ensacadora || s?.envasadora || 1) === 1).length;
    const env2Count = dbSamples.filter((s: any) => (s?.ensacadora || s?.envasadora) === 2).length;
    const dbCompleted = env1Count >= targetPerEnsacadora && env2Count >= targetPerEnsacadora;
    const dbSavedAt = dbCompleted ? (row.sampling_completed_at || null) : null;

    // Si la base de datos no tiene muestras, limpiar cualquier clave huérfana de localStorage
    if (dbCount === 0 && typeof window !== "undefined") {
        const id = row.id || (row as any).order_number || row.folio;
        const keysToClean = [
            `ensacadora_sampling_order_${id}`,
            `ensacadora_sampling_${id}`,
            `envasadora_sampling_order_${id}`,
            `envasadora_sampling_${id}`,
            row.folio ? `ensacadora_sampling_order_${row.folio}` : null,
            row.folio ? `ensacadora_sampling_${row.folio}` : null,
            row.folio ? `envasadora_sampling_order_${row.folio}` : null,
            row.folio ? `envasadora_sampling_${row.folio}` : null,
            row.id ? `ensacadora_sampling_order_${row.id}` : null,
            row.id ? `ensacadora_sampling_${row.id}` : null,
            "ensacadora_sampling_draft_temp",
            "envasadora_sampling_draft_temp",
        ].filter(Boolean) as string[];
        keysToClean.forEach((k) => {
            try { localStorage.removeItem(k); } catch (e) {}
        });
    }

    return {
        isEnvasado: true,
        isCompleted: dbCompleted,
        samplesCount: dbCount,
        targetSamples,
        targetPerEnsacadora,
        env1Count,
        env2Count,
        savedAt: dbSavedAt,
    };
};

export default function ShipmentProcess({
    auth,
    is_estibadores_module = false,
    context_module = "",
    lots = [],
    squad_leaders = [],
    assistants = [],
    verifiers = [],
    initial_history = [],
    initial_incidents = [],
    warehouse_bagging_machines = [],
    packaging_equipments = [],
}: Props) {
    const [estibadoresTab, setEstibadoresTab] = useState<"menu" | "nota_estiba" | "asignacion">(() => {
        if (typeof window !== "undefined") {
            const params = new URLSearchParams(window.location.search);
            const tabParam = params.get("tab");
            if (tabParam === "nota_estiba" || tabParam === "asignacion") {
                return tabParam;
            }
        }
        return "menu";
    });

    const totalTolvasCount = useMemo(() => {
        return Math.max(5, (warehouse_bagging_machines || []).length);
    }, [warehouse_bagging_machines]);

    const assignedTolvasCount = useMemo(() => {
        return (warehouse_bagging_machines || []).filter((c: any) => c.assistant_name).length;
    }, [warehouse_bagging_machines]);

    const [currentStep, setCurrentStep] = useState<1 | 2>(1);
    const [history, setHistory] = useState<HistoryItem[]>(initial_history);
    const [incidents, setIncidents] = useState<any[]>(initial_incidents || []);
    const [isIncidentsOpen, setIsIncidentsOpen] = useState(false);
    const [incidentsSearch, setIncidentsSearch] = useState("");
    const [searchQr, setSearchQr] = useState("");
    const [isSearchingQr, setIsSearchingQr] = useState(false);
    const [isCameraOpen, setIsCameraOpen] = useState(false);
    const [scannedOrder, setScannedOrder] = useState<any>(null);
    const hasOpenedAdjustmentRef = useRef<Set<string>>(new Set());

    const refreshIncidents = async () => {
        try {
            const res = await axios.get(route("documentation.shipment-orders.sampling-incidents"));
            if (res.data?.incidents) {
                setIncidents(res.data.incidents);
            }
        } catch (e) {
            console.error("Error al refrescar incidencias:", e);
        }
    };

    const filteredIncidents = useMemo(() => {
        if (!incidentsSearch.trim()) return incidents;
        const q = incidentsSearch.toLowerCase().trim();
        return incidents.filter((inc) => {
            const folio = (inc.order_folio || "").toLowerCase();
            const user = (inc.unlocked_by_name || "").toLowerCase();
            const assistant = (inc.assistant_name || "").toLowerCase();
            const wh = (inc.warehouse || "").toLowerCase();
            const reason = (inc.reason || "").toLowerCase();
            return folio.includes(q) || user.includes(q) || assistant.includes(q) || wh.includes(q) || reason.includes(q);
        });
    }, [incidents, incidentsSearch]);

    // Reporte histórico de incidencias (filtrable por fecha y almacén)
    const todayStr = () => {
        const d = new Date();
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
    };
    const [isIncidentsReportOpen, setIsIncidentsReportOpen] = useState(false);
    const [reportStart, setReportStart] = useState(todayStr());
    const [reportEnd, setReportEnd] = useState(todayStr());
    const [reportWarehouse, setReportWarehouse] = useState("");
    const [reportRows, setReportRows] = useState<any[]>([]);
    const [reportWarehouses, setReportWarehouses] = useState<string[]>([]);
    const [reportLoading, setReportLoading] = useState(false);

    const fetchIncidentsReport = async () => {
        setReportLoading(true);
        try {
            const res = await axios.get(route("documentation.shipment-orders.sampling-incidents"), {
                params: {
                    report: 1,
                    start_date: reportStart,
                    end_date: reportEnd,
                    warehouse: reportWarehouse || undefined,
                },
            });
            setReportRows(res.data?.incidents || []);
            setReportWarehouses(res.data?.warehouses || []);
        } catch (e) {
            console.error("Error al cargar reporte de incidencias:", e);
        } finally {
            setReportLoading(false);
        }
    };

    const printIncidentsReport = () => {
        const esc = (v: any) =>
            String(v ?? "")
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;");
        const rowsHtml = reportRows.length
            ? reportRows
                  .map(
                      (inc: any, idx: number) => `<tr class="${idx % 2 === 1 ? "alt" : ""}">
                        <td class="folio">${esc(inc.order_folio || "N/A")}</td>
                        <td>${esc(inc.warehouse || "N/A")}</td>
                        <td>${esc(inc.unlocked_by_name || "N/A")}</td>
                        <td class="nowrap">${esc(inc.unlocked_at_formatted || "N/A")}</td>
                        <td class="center"><span class="badge">${esc(inc.unlock_count || 1)}</span></td>
                        <td>${esc(inc.assistant_name || "No asignado")}</td>
                        <td>${esc(inc.reason || "-")}</td>
                    </tr>`
                  )
                  .join("")
            : `<tr><td colspan="7" class="empty">No hay incidencias registradas con los filtros seleccionados.</td></tr>`;

        const generatedAt = new Date().toLocaleString("es-MX");

        const html = `<!DOCTYPE html><html><head><meta charset="utf-8" />
            <title>Reporte de Incidencias de Muestreo</title>
            <style>
                @page { size: landscape; margin: 12mm; }
                * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
                body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; font-size: 11px; margin: 0; padding: 0; }
                .header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 3px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 12px; }
                .brand { font-size: 10px; font-weight: 700; color: #4f46e5; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 2px; }
                h1 { font-size: 18px; font-weight: 800; color: #0f172a; margin: 0; letter-spacing: -0.01em; }
                .meta-right { text-align: right; font-size: 10px; color: #475569; }
                .summary { display: flex; gap: 10px; margin-bottom: 12px; }
                .pill { background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 6px; padding: 6px 10px; font-size: 10px; color: #334155; }
                .pill strong { color: #0f172a; font-weight: 700; }
                table { width: 100%; border-collapse: collapse; border: 1px solid #cbd5e1; }
                th { background: #1e3a8a; color: #ffffff; text-transform: uppercase; font-size: 9.5px; font-weight: 700; letter-spacing: 0.04em; padding: 8px 8px; text-align: left; border: 1px solid #1e3a8a; }
                th.center, td.center { text-align: center; }
                td { border: 1px solid #e2e8f0; padding: 7px 8px; vertical-align: top; line-height: 1.35; }
                tr.alt td { background: #f8fafc; }
                td.folio { font-weight: 700; color: #1e3a8a; white-space: nowrap; }
                td.nowrap { white-space: nowrap; color: #475569; }
                .badge { display: inline-block; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; border-radius: 999px; padding: 1px 7px; font-weight: 700; font-size: 10px; }
                td.empty { text-align: center; padding: 28px; color: #64748b; font-style: italic; background: #f8fafc; }
            </style></head><body>
            <div class="header">
                <div>
                    <div class="brand">Pro-Agroindustria • Gestión de Embarques (APT)</div>
                    <h1>Reporte de Incidencias de Muestreo</h1>
                </div>
                <div class="meta-right">Generado: ${esc(generatedAt)}</div>
            </div>
            <div class="summary">
                <div class="pill"><strong>Periodo:</strong> ${esc(reportStart)} al ${esc(reportEnd)}</div>
                <div class="pill"><strong>Almacén:</strong> ${esc(reportWarehouse || "Todos")}</div>
                <div class="pill"><strong>Total de registros:</strong> ${esc(reportRows.length)}</div>
            </div>
            <table><thead><tr>
                <th>Folio Orden</th><th>Almacén</th><th>Quién Desbloqueó</th><th>Fecha y Hora</th><th class="center">Veces</th><th>Auxiliar de Muestras</th><th>Motivo / Detalle</th>
            </tr></thead><tbody>${rowsHtml}</tbody></table>
            </body></html>`;

        const iframe = document.createElement("iframe");
        iframe.style.position = "fixed";
        iframe.style.right = "0";
        iframe.style.bottom = "0";
        iframe.style.width = "0";
        iframe.style.height = "0";
        iframe.style.border = "0";
        document.body.appendChild(iframe);

        const doc = iframe.contentWindow?.document;
        if (!doc) {
            document.body.removeChild(iframe);
            return;
        }
        doc.open();
        doc.write(html);
        doc.close();

        const cleanup = () => {
            if (iframe.parentNode) {
                iframe.parentNode.removeChild(iframe);
            }
        };

        setTimeout(() => {
            iframe.contentWindow?.focus();
            iframe.contentWindow?.print();
            setTimeout(cleanup, 1000);
        }, 250);
    };

    useEffect(() => {
        if (isIncidentsReportOpen) {
            fetchIncidentsReport();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isIncidentsReportOpen]);

    // Active Warehouse & Cubicle Selection
    const [selectedWarehouseId, setSelectedWarehouseId] = useState<number>(() => {
        const saved = typeof window !== "undefined" ? localStorage.getItem("shipment_process_selected_warehouse") : null;
        if (saved) {
            const num = parseInt(saved, 10);
            if (num >= 1 && num <= 5) return num;
        }
        return 1;
    });

    const [selectedCubicle, setSelectedCubicle] = useState<number | null>(() => {
        const saved = typeof window !== "undefined" ? localStorage.getItem("shipment_process_selected_cubicle") : null;
        if (saved && saved !== "all") {
            const num = parseInt(saved, 10);
            if (num >= 1 && num <= 8) return num;
        }
        return null;
    });

    const [isWarehouseModalOpen, setIsWarehouseModalOpen] = useState(false);

    // Form fields
    const [warehouse, setWarehouse] = useState<string>(() => `Almacen ${selectedWarehouseId}`);
    const [selectedLotId, setSelectedLotId] = useState<string>("");
    const [squadLeader, setSquadLeader] = useState<string>(squad_leaders[0] || "");
    const [loadingAssistant, setLoadingAssistant] = useState<string>("");
    const [stowageCount, setStowageCount] = useState<string>("");
    const [verifier, setVerifier] = useState<string>("");
    const [estibaObservations, setEstibaObservations] = useState<string>("");
    const [avgUnitWeight, setAvgUnitWeight] = useState<string>("");
    const [stowageGroups, setStowageGroups] = useState<Array<{ count: number; sacks: number }>>([]);
    const [isSaving, setIsSaving] = useState(false);

    // Configuración y validación automática de auxiliar y ensacadoras según el Auxiliar de Carga seleccionado
    const selectedAssistantAssignment = useMemo(() => {
        if (!loadingAssistant || !loadingAssistant.trim()) return null;
        if (!warehouse_bagging_machines || warehouse_bagging_machines.length === 0) return null;

        const normSelected = loadingAssistant.trim().toUpperCase();
        const found = warehouse_bagging_machines.find(
            (c: any) => (c.assistant_name || "").trim().toUpperCase() === normSelected
        );
        if (!found) return null;

        const targetWhStr = (found.warehouse || "").toLowerCase();
        const m = targetWhStr.match(/\d+/);
        const whNum = found.warehouse_number || (m ? parseInt(m[0], 10) : 1);
        const isFer =
            found.company === "FERTINAL" ||
            (found.hopper_tag && found.hopper_tag.includes("-F"));
        const defaultLeft = isFer
            ? `ENS-F0${whNum * 2 - 1}`
            : whNum >= 5
            ? `ENS-P${whNum * 2 - 1}`
            : `ENS-P0${whNum * 2 - 1}`;
        const defaultRight = isFer
            ? `ENS-F0${whNum * 2}`
            : whNum >= 5
            ? `ENS-P${whNum * 2}`
            : `ENS-P0${whNum * 2}`;
        const defaultHopper = isFer ? `LE-F0${whNum}` : `LE-P0${whNum}`;

        const formattedWarehouse = (found.warehouse || `Almacén 0${whNum}`)
            .replace("Almac?n", "Almacén")
            .replace("Almacen", "Almacén");

        return {
            whNum,
            warehouseName: formattedWarehouse,
            cubicle: found.cubicle || null,
            leftTag: found.left_tag || defaultLeft,
            rightTag: found.right_tag || defaultRight,
            hopperTag: found.hopper_tag || defaultHopper,
            assistantName: found.assistant_name,
        };
    }, [loadingAssistant, warehouse_bagging_machines]);

    const buildStowagesArray = (groups: Array<{ count: number; sacks: number }>): (number | null)[] => {
        const arr: (number | null)[] = Array(24).fill(null);
        let idx = 0;
        for (const g of groups) {
            for (let i = 0; i < g.count && idx < 24; i++) {
                arr[idx] = g.sacks;
                idx++;
            }
        }
        return arr;
    };

    const totalEstibasCaptured = useMemo(
        () => stowageGroups.reduce((sum, g) => sum + g.count, 0),
        [stowageGroups]
    );

    const totalSacksCaptured = useMemo(
        () => stowageGroups.reduce((sum, g) => sum + g.count * g.sacks, 0),
        [stowageGroups]
    );

    const expectedSacksForOrder = useMemo(() => {
        if (!scannedOrder) return 0;
        const tons = parseFloat(String(scannedOrder.programmed_tons ?? scannedOrder.programmed_weight ?? 0));
        const sacksStr = String(scannedOrder.sacks_count ?? "").trim();

        if (!isNaN(tons) && tons > 0) {
            if (sacksStr.toUpperCase().includes("KG")) {
                const size = parseInt(sacksStr.replace(/\D/g, ""), 10);
                if (!isNaN(size) && size > 0) {
                    return Math.round((tons * 1000) / size);
                }
            }
            const pres = `${scannedOrder.presentation || ""} ${scannedOrder.product || ""} ${scannedOrder.product_text || ""}`.toUpperCase();
            if (pres.includes("25")) return Math.round(tons * 40);
            if (pres.includes("50")) return Math.round(tons * 20);
            if (pres.includes("200")) return Math.round(tons * 5);
            if (pres.includes("500")) return Math.round(tons * 2);
            if (pres.includes("1000")) return Math.round(tons * 1);
        }

        if (sacksStr && !sacksStr.toUpperCase().includes("KG")) {
            const numericSacks = parseInt(sacksStr.replace(/\D/g, ""), 10);
            if (!isNaN(numericSacks) && numericSacks > 0) {
                return numericSacks;
            }
        }

        if (!isNaN(tons) && tons > 0) {
            return Math.round(tons * 40);
        }
        return 0;
    }, [scannedOrder]);

    const handleAddStowageGroup = async () => {
        const remaining = 24 - totalEstibasCaptured;
        if (remaining <= 0) {
            Swal.fire({
                icon: "info",
                title: "Límite alcanzado",
                text: "Ya se completaron las 24 estibas máximas.",
                confirmButtonColor: "#4f46e5",
            });
            return;
        }

        const remainingSacks = expectedSacksForOrder > 0 ? Math.max(0, expectedSacksForOrder - totalSacksCaptured) : null;
        if (expectedSacksForOrder > 0 && remainingSacks !== null && remainingSacks <= 0) {
            Swal.fire({
                icon: "info",
                title: "Sacos Completados",
                html: `Ya se completaron los <b>${expectedSacksForOrder} sacos</b> programados para esta orden (${scannedOrder?.programmed_tons || ""} TM).<br/><span class="text-xs text-slate-500">Si desea modificar la distribución, elimine primero un grupo de estibas.</span>`,
                confirmButtonColor: "#4f46e5",
            });
            return;
        }

        const startIdx = totalEstibasCaptured + 1;
        const sacksBannerHtml = expectedSacksForOrder > 0
            ? `<div class="p-2.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs text-indigo-950 flex items-center justify-between">
                    <span>Programados: <b>${expectedSacksForOrder} sacos</b></span>
                    <span>Capturados: <b>${totalSacksCaptured}</b></span>
                    <span class="font-extrabold text-indigo-700">Restan: ${remainingSacks} sacos</span>
               </div>`
            : "";

        const { value: formValues } = await Swal.fire({
            title: "Agregar Estibas y Sacos",
            html: `
                <div class="text-left space-y-3">
                    <p class="text-xs text-slate-600">
                        Se asignará consecutivamente a partir del lugar <b>#${startIdx}</b> (disponibles: <b>${remaining}</b> estiba(s)).
                    </p>
                    ${sacksBannerHtml}
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Cantidad de estibas</label>
                        <input id="swal-est-count" type="number" min="1" max="${remaining}" class="swal2-input !m-0 !w-full" placeholder="Ej: 9 (o 1 para el lugar ${startIdx})" autofocus />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Número de sacos por estiba</label>
                        <input id="swal-est-sacks" type="number" min="1" ${remainingSacks !== null ? `max="${remainingSacks}"` : ""} class="swal2-input !m-0 !w-full" placeholder="Ej: 120" />
                    </div>
                </div>
            `,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: "Agregar",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#4f46e5",
            preConfirm: () => {
                const cnt = parseInt((document.getElementById("swal-est-count") as HTMLInputElement)?.value || "0", 10);
                const sck = parseInt((document.getElementById("swal-est-sacks") as HTMLInputElement)?.value || "0", 10);
                if (!cnt || cnt < 1 || cnt > remaining) {
                    Swal.showValidationMessage(`La cantidad de estibas debe estar entre 1 y ${remaining}.`);
                    return false;
                }
                if (!sck || sck < 1) {
                    Swal.showValidationMessage("Ingrese un número válido de sacos mayor a 0.");
                    return false;
                }
                const addedSacks = cnt * sck;
                if (expectedSacksForOrder > 0 && remainingSacks !== null && addedSacks > remainingSacks) {
                    Swal.showValidationMessage(
                        `El subtotal a agregar (${cnt} × ${sck} = ${addedSacks} sacos) excede los ${remainingSacks} sacos restantes de la orden (Total programado: ${expectedSacksForOrder} sacos).`
                    );
                    return false;
                }
                return { cnt, sck };
            },
        });

        if (formValues) {
            setStowageGroups((prev) => [...prev, { count: formValues.cnt, sacks: formValues.sck }]);
        }
    };

    const totalSamples = "80";

    const isEnvasado = useMemo(() => isRowEnvasado(scannedOrder), [scannedOrder]);

    const suggestedSamplesPerStowage = useMemo(() => {
        const estibas = parseFloat(stowageCount);
        if (!estibas || isNaN(estibas) || estibas <= 0) return "";
        const result = 80 / estibas;
        if (Number.isInteger(result)) {
            return result.toString();
        }
        return parseFloat(result.toFixed(2)).toString();
    }, [stowageCount]);

    // Success Modal & Sampling Modal & Print Documents Modal & Plan de Estiba
    const [showSuccessModal, setShowSuccessModal] = useState(false);
    const [isSamplingModalOpen, setIsSamplingModalOpen] = useState(false);
    const [activeSamplingOrder, setActiveSamplingOrder] = useState<any>(null);
    const [isStowageModalOpen, setIsStowageModalOpen] = useState(false);
    const [activeStowageOrder, setActiveStowageOrder] = useState<any>(null);
    const [isPrintModalOpen, setIsPrintModalOpen] = useState(false);
    const [printOrderData, setPrintOrderData] = useState<any>(null);
    const [printSamplesData, setPrintSamplesData] = useState<any[]>([]);
    const [samplingRevision, setSamplingRevision] = useState(0);

    // VoBo Authorization Modal (Supervisor selects Lote & Almacén)
    const [isVoboModalOpen, setIsVoboModalOpen] = useState(false);
    const [voboTargetOrder, setVoboTargetOrder] = useState<any>(null);
    const [voboSelectedLotId, setVoboSelectedLotId] = useState<string>("");
    const [voboSelectedWarehouse, setVoboSelectedWarehouse] = useState<string>("");
    const [voboSelectedCubicle, setVoboSelectedCubicle] = useState<string>("");
    const [isSubmittingVobo, setIsSubmittingVobo] = useState(false);

    const filteredLotsForVoBo = useMemo(() => {
        if (!voboSelectedWarehouse) return lots;
        const whNum = normalizeWarehouseNumber(voboSelectedWarehouse);
        if (!whNum) return lots;
        return lots.filter((lot) => normalizeWarehouseNumber(lot.warehouse) === whNum);
    }, [lots, voboSelectedWarehouse]);

    const playAlertSound = () => {
        try {
            const AudioContextClass = window.AudioContext || (window as any).webkitAudioContext;
            if (!AudioContextClass) return;
            const audioCtx = new AudioContextClass();
            const now = audioCtx.currentTime;

            // Primer tono
            const osc1 = audioCtx.createOscillator();
            const gain1 = audioCtx.createGain();
            osc1.type = "sine";
            osc1.frequency.setValueAtTime(587.33, now); // D5
            gain1.gain.setValueAtTime(0.18, now);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.22);
            osc1.connect(gain1);
            gain1.connect(audioCtx.destination);
            osc1.start(now);
            osc1.stop(now + 0.22);

            // Segundo tono
            const osc2 = audioCtx.createOscillator();
            const gain2 = audioCtx.createGain();
            osc2.type = "sine";
            osc2.frequency.setValueAtTime(880, now + 0.16); // A5
            gain2.gain.setValueAtTime(0.22, now + 0.16);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.45);
            osc2.connect(gain2);
            gain2.connect(audioCtx.destination);
            osc2.start(now + 0.16);
            osc2.stop(now + 0.45);
        } catch (e) {
            // Audio context safely ignored if blocked by autoplay policy
        }
    };

    const previousBlockedOrdersRef = useRef<Set<string>>(
        new Set(
            (initial_history || [])
                .filter((h: any) => Boolean(h.is_sampling_blocked))
                .map((h: any) => String(h.id || h.folio))
        )
    );

    const blockedOrders = useMemo(() => {
        return history.filter((h: any) => Boolean(h.is_sampling_blocked));
    }, [history]);

    // Sondeo periódico para reflejar bloqueos y desbloqueos en tiempo real
    useEffect(() => {
        const interval = setInterval(() => {
            if (!isStowageModalOpen && !isPrintModalOpen && !isSamplingModalOpen && !Swal.isVisible()) {
                refreshHistory();
            }
        }, 3000);
        return () => clearInterval(interval);
    }, [isStowageModalOpen, isPrintModalOpen, isSamplingModalOpen]);

    const userRoles: any[] = auth?.user?.roles || [];
    const isAdmin = useMemo(() => {
        return userRoles.some((r: any) => {
            const name = (typeof r === "string" ? r : r.name || "").toLowerCase();
            return name === "admin" || name === "administrador" || name === "super-admin";
        }) || Boolean(auth?.user?.is_admin) || (auth?.user?.name || "").toLowerCase().includes("admin");
    }, [userRoles, auth?.user]);

    const isControlAlmacenRole = useMemo(() => {
        if (isAdmin) return false;
        return userRoles.some((r: any) => {
            const name = (typeof r === "string" ? r : r.name || "").toLowerCase();
            return name === "control de almacen" || name === "control de almacén";
        });
    }, [userRoles, isAdmin]);

    const isEstibadorRole = useMemo(() => {
        if (isAdmin) return false;
        return userRoles.some((r: any) => {
            const name = (typeof r === "string" ? r : r.name || "").toLowerCase();
            return name === "estibador" || name === "estibadores";
        });
    }, [userRoles, isAdmin]);

    const isEncargadoEstibadoresRole = useMemo(() => {
        if (isAdmin) return false;
        return userRoles.some((r: any) => {
            const name = (typeof r === "string" ? r : r.name || "").toLowerCase();
            return name === "encargado de estibadores";
        });
    }, [userRoles, isAdmin]);

    // Determina si está en el módulo o con rol de Estibadores
    const isEstibadorUser = Boolean(
        is_estibadores_module ||
        context_module === "estibadores" ||
        isEstibadorRole ||
        isEncargadoEstibadoresRole ||
        (typeof window !== "undefined" && (window.location.pathname.includes("estibadores") || window.location.href.includes("estibadores")))
    );

    const assignedAssistantNamesForWarehouse = useMemo(() => {
        if (!isEstibadorUser) return null;
        if (!Array.isArray(warehouse_bagging_machines)) return [];

        const names: string[] = [];
        for (const c of warehouse_bagging_machines) {
            const cNum = c.warehouse_number || normalizeWarehouseNumber(c.warehouse);
            if (cNum === selectedWarehouseId) {
                if ((selectedWarehouseId === 4 || selectedWarehouseId === 5) && selectedCubicle !== null && c.cubicle) {
                    const cubNum = parseInt(String(c.cubicle).replace(/\D+/g, ""), 10);
                    if (!isNaN(cubNum) && cubNum !== selectedCubicle) continue;
                }
                const name = (c.assistant_name || "").trim();
                if (name) names.push(name);
            }
        }
        return Array.from(new Set(names));
    }, [isEstibadorUser, warehouse_bagging_machines, selectedWarehouseId, selectedCubicle]);

    useEffect(() => {
        if (!isEstibadorUser || !assignedAssistantNamesForWarehouse) return;
        if (!loadingAssistant) return;
        const norm = loadingAssistant.trim().toUpperCase();
        const isAllowed = assignedAssistantNamesForWarehouse.some((n) => n.trim().toUpperCase() === norm);
        if (!isAllowed) {
            setLoadingAssistant("");
        }
    }, [isEstibadorUser, assignedAssistantNamesForWarehouse, loadingAssistant]);

    const isStowagePlanCompleted = (row: any): boolean => {
        if (!row) return false;
        if (row.stowage_plan_status === "completed") return true;
        if (row.stowage_plan_saved_at) return true;
        if (row.stowage_plan && typeof row.stowage_plan === "object") {
            const st = row.stowage_plan;
            if (st.operator_name || st.unit_type || (Array.isArray(st.stowages) && st.stowages.length > 0)) {
                return true;
            }
        }
        return false;
    };

    const isVoBoApproved = (row: any): boolean => {
        if (!row) return false;
        let plan = row.stowage_plan;
        if (typeof plan === "string") {
            try { plan = JSON.parse(plan); } catch { plan = {}; }
        }
        const hasVoboBy = Boolean(row.vobo_by || plan?.vobo_by || row.finished_at || (Array.isArray(row.samples) && row.samples.length > 0));
        const status = row.vobo_status ?? plan?.vobo_status;
        return status === "approved" && hasVoboBy;
    };

    const isSamplingReleased = (row: any): boolean => {
        if (!row) return false;
        if (row.transpaleo_from_order_id) return true;
        const slStatus = row.second_lot_status || row.stowage_plan?.second_lot_status;
        if (slStatus === "in_progress" || slStatus === "lot_assigned") {
            return Boolean(row.finished_at) && (row.sampling_release_status || row.stowage_plan?.sampling_release_status) === "released";
        }
        return Boolean(row.finished_at) || (row.sampling_release_status || row.stowage_plan?.sampling_release_status) === "released";
    };

    const isSecondLotActive = (row: any): boolean => {
        if (!row) return false;
        const slStatus = row.second_lot_status || row.stowage_plan?.second_lot_status;
        return slStatus === "in_progress" || slStatus === "lot_assigned" || slStatus === "pending_tare";
    };

    const getSplitLotRound = (row: any): number => {
        if (!row) return 1;
        return Number(row.split_lot_round || row.stowage_plan?.split_lot_round || 2);
    };

    const getSplitLotLabel = (row: any): string => {
        return getSplitLotRound(row) >= 3 ? "3er Lote" : "2do Lote";
    };

    const isSecondLotPendingAssignment = (row: any): boolean => {
        if (!row) return false;
        const slStatus = row.second_lot_status || row.stowage_plan?.second_lot_status;
        const assigned = Boolean(row.second_lot_assigned || row.stowage_plan?.second_lot_assigned || slStatus === "lot_assigned");
        return (slStatus === "in_progress" || slStatus === "pending_tare") && !assigned;
    };

    const isInAptProcess = (row: any): boolean => {
        if (!row) return false;
        if (isVoBoApproved(row)) return true;
        if (Array.isArray(row.samples) && row.samples.length > 0) return true;
        if (row.finished_at) return true;
        return false;
    };

    const handleApproveVoBo = (row: any) => {
        const targetId = row?.id || row?.shipment_order_id || row?.history_id;
        if (!targetId) return;
        setVoboTargetOrder(row);
        const wh = `Almacen ${selectedWarehouseId || 1}`;
        setVoboSelectedWarehouse(wh);
        const initLotId = row?.lot_id ? String(row.lot_id) : "";
        const matchedLot = lots.find(l => String(l.id) === initLotId);
        if (matchedLot && normalizeWarehouseNumber(matchedLot.warehouse) === normalizeWarehouseNumber(wh)) {
            setVoboSelectedLotId(initLotId);
            setVoboSelectedCubicle(row?.cubicle || matchedLot?.cubicle || "");
        } else {
            setVoboSelectedLotId("");
            setVoboSelectedCubicle(row?.cubicle || "");
        }
        setIsVoboModalOpen(true);
    };

    const handleConfirmVoBo = async () => {
        if (!voboTargetOrder) return;
        const targetId = voboTargetOrder.id || voboTargetOrder.shipment_order_id || voboTargetOrder.history_id;
        if (!targetId) return;

        if (!voboSelectedLotId) {
            Swal.fire({
                icon: "warning",
                title: "Lote requerido",
                text: "Por favor seleccione el lote que cargará antes de autorizar el VoBo.",
                confirmButtonColor: "#16a34a",
            });
            return;
        }

        if (!voboSelectedWarehouse) {
            Swal.fire({
                icon: "warning",
                title: "Almacén requerido",
                text: "Por favor indique el almacén correspondiente antes de autorizar el VoBo.",
                confirmButtonColor: "#16a34a",
            });
            return;
        }

        const isTargetEnvasado = isRowEnvasado(voboTargetOrder);
        const isTargetSecondLot = isSecondLotActive(voboTargetOrder);
        setIsSubmittingVobo(true);
        try {
            const res = await axios.post(
                route("documentation.shipment-orders.vobo-stowage-plan", targetId),
                {
                    lot_id: voboSelectedLotId,
                    warehouse: voboSelectedWarehouse,
                    cubicle: voboSelectedCubicle || null,
                }
            );
            setIsVoboModalOpen(false);
            setVoboTargetOrder(null);
            await refreshHistory();
            Swal.fire({
                icon: "success",
                title: isTargetSecondLot
                    ? `¡${getSplitLotLabel(voboTargetOrder)} / Almacén Asignado!`
                    : (isTargetEnvasado ? "¡VoBo Autorizado!" : "¡Lote / Almacén Actualizado!"),
                text: res.data?.message || (
                    isTargetSecondLot
                        ? `Se actualizó el ${getSplitLotLabel(voboTargetOrder).toLowerCase()} y almacén correctamente.`
                        : "VoBo registrado correctamente con lote y almacén asignados."
                ),
                timer: 2500,
                showConfirmButton: false,
            });
        } catch (error: any) {
            Swal.fire({
                icon: "error",
                title: "Error al autorizar VoBo",
                text: error.response?.data?.message || "No se pudo registrar el VoBo.",
                confirmButtonColor: "#4f46e5",
            });
        } finally {
            setIsSubmittingVobo(false);
        }
    };

    const handleRemoteUnlock = (row: any) => {
        handleOpenSampling(row);
    };

    // Escuchar apertura directa del modal completo de capturas desde alertas globales o parámetros URL (?openSampling=..., ?openAdjustment=..., ?openStowage=...)
    useEffect(() => {
        const handleOpenFromEvent = (e: any) => {
            const targetId = e.detail?.id || e.detail?.folio || e.detail?.oe_folio;
            if (targetId && history && history.length > 0) {
                const match = history.find(
                    (h: any) =>
                        String(h.id) === String(targetId) ||
                        String(h.shipment_order_id) === String(targetId) ||
                        String(h.folio) === String(targetId) ||
                        String(h.oe_folio) === String(targetId)
                );
                if (match) {
                    if (match.stowage_plan?.weight_adjustment_status === "pending" || match.weight_adjustment_status === "pending") {
                        if (!isEstibadorUser) {
                            handleOpenStowagePlan(match);
                        }
                    } else {
                        handleOpenSampling(match);
                    }
                }
            }
        };

        window.addEventListener("open-sampling-modal", handleOpenFromEvent);

        try {
            const params = new URLSearchParams(window.location.search);
            const openSamplingId = params.get("openSampling");
            const openAdjustmentId = params.get("openAdjustment") || params.get("openStowage");
            const targetId = openAdjustmentId || openSamplingId;

            if (targetId && history && history.length > 0) {
                const match = history.find(
                    (h: any) =>
                        String(h.id) === String(targetId) ||
                        String(h.shipment_order_id) === String(targetId) ||
                        String(h.folio) === String(targetId) ||
                        String(h.oe_folio) === String(targetId)
                );
                if (match) {
                    const matchKey = String(match.id || match.shipment_order_id || match.folio);
                    if (!hasOpenedAdjustmentRef.current.has(matchKey) && !Swal.isVisible()) {
                        hasOpenedAdjustmentRef.current.add(matchKey);
                        if (openAdjustmentId || match.stowage_plan?.weight_adjustment_status === "pending" || match.weight_adjustment_status === "pending") {
                            if (!isEstibadorUser) {
                                handleDirectReturnToScale(match);
                            }
                        } else {
                            handleOpenSampling(match);
                        }
                    }
                    const fromParam = params.get("from");
                    const newUrl = window.location.pathname + (fromParam ? `?from=${fromParam}` : "");
                    window.history.replaceState({}, "", newUrl);
                }
            }
        } catch (e) {}

        return () => {
            window.removeEventListener("open-sampling-modal", handleOpenFromEvent);
        };
    }, [history]);

    const handleDirectReturnToScale = async (orderItem: any) => {
        if (!orderItem) return;
        if (isEstibadorUser) {
            Swal.fire({
                icon: "warning",
                title: "Acción No Autorizada",
                text: "El ajuste de peso solo puede realizarlo Control de Almacén, Supervisión PROAGRO o Auxiliar de Supervisión.",
                confirmButtonColor: "#4f46e5",
                confirmButtonText: "Entendido",
            });
            return;
        }
        const safeFolio = orderItem.folio || orderItem.oe_folio || "";
        const targetId = orderItem.id || orderItem.shipment_order_id || orderItem.history_id;
        const currentStowagePlan = orderItem.stowage_plan || {};

        const rawAdj = currentStowagePlan.adjustment;
        const rawJust = currentStowagePlan.justification;
        const hasAdj = rawAdj !== null && rawAdj !== undefined && String(rawAdj).trim() !== "" && String(rawAdj).toLowerCase() !== "null";
        const hasJust = rawJust !== null && rawJust !== undefined && String(rawJust).trim() !== "" && String(rawJust).toLowerCase() !== "null";

        const adjDisplay = hasAdj ? String(rawAdj) : null;
        const justDisplay = hasJust ? String(rawJust) : null;
        const basculaReason = currentStowagePlan.weight_adjustment_notes || currentStowagePlan.weight_adjustment_diff || "";

        let summaryHtml = "";
        if (adjDisplay) {
            summaryHtml = `
                <div><b>Ajuste Aplicado:</b> ${adjDisplay} sacos</div>
                <div><b>Justificación:</b> ${justDisplay || "Sin justificación"}</div>
            `;
        } else if (basculaReason) {
            summaryHtml = `
                <div><b>Motivo Báscula:</b> ${basculaReason}</div>
                <div><b>Estado:</b> Ajuste de peso realizado en almacén</div>
            `;
        } else {
            summaryHtml = `
                <div><b>Estado:</b> Ajuste de estiba / peso completado</div>
            `;
        }

        const { value: obs, isConfirmed } = await Swal.fire({
            title: "Regresar Unidad a Báscula",
            html: `
                <div style="text-align: left; font-size: 0.88rem;">
                    <p style="margin-bottom: 0.6rem; color: #374151;">
                        Se guardará el ajuste de estiba y la unidad <b>${safeFolio}</b> regresará a <b>Báscula</b> para verificar su peso.
                    </p>
                    <div style="background-color: #fef3c7; border: 1px solid #fde68a; border-radius: 0.6rem; padding: 0.6rem; font-family: monospace; font-size: 0.82rem; line-height: 1.4; color: #78350f; margin-bottom: 0.75rem;">
                        ${summaryHtml}
                    </div>
                    <label style="display: block; font-weight: bold; font-size: 0.82rem; margin-bottom: 0.3rem; color: #1f2937;">
                        Observación para el Registro de Incidencias (Obligatorio):
                    </label>
                    <textarea id="direct_adjustment_notes" class="swal2-textarea" style="margin: 0; width: 100%; box-sizing: border-box; font-size: 0.85rem; border-radius: 0.5rem; height: 80px;"></textarea>
                </div>
            `,
            icon: "info",
            showCancelButton: true,
            confirmButtonText: "Guardar y Enviar a Báscula",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#16a34a",
            cancelButtonColor: "#6b7280",
            customClass: { container: "!z-[999999]" },
            preConfirm: () => {
                const text = (document.getElementById("direct_adjustment_notes") as HTMLTextAreaElement)?.value?.trim();
                if (!text) {
                    Swal.showValidationMessage("Debe ingresar la observación para el registro de incidencias.");
                    return false;
                }
                return text;
            }
        });

        if (!isConfirmed || !obs) return;

        try {
            Swal.fire({
                title: "Enviando a Báscula...",
                text: "Registrando ajuste e incidencia...",
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            const payload: any = {
                send_to_scale_verify: true,
                weight_adjustment_observation: obs,
                stowage_plan: {
                    ...currentStowagePlan,
                    weight_adjustment_status: "adjusted",
                    weight_adjustment_resolution_notes: obs
                },
                shipment_order_id: orderItem.shipment_order_id || orderItem.id,
                history_id: orderItem.history_id || orderItem.id,
                folio: safeFolio
            };

            await axios.post(
                route("documentation.shipment-orders.save-stowage-plan", targetId),
                payload
            );

            await refreshHistory();
            await refreshIncidents();

            Swal.fire({
                icon: "success",
                title: "¡Ajuste Guardado y Enviado a Báscula!",
                html: `Se registró la observación en el módulo de <b>Incidencias</b>.<br/><br/><b>La unidad ${safeFolio} ya puede regresar a Báscula para verificar peso y generar su ticket.</b>`,
                confirmButtonColor: "#16a34a",
                confirmButtonText: "Entendido",
            });
        } catch (error: any) {
            console.error("Error sending to scale:", error);
            const msg = error.response?.data?.message || "Ocurrió un error al enviar la unidad a báscula.";
            Swal.fire({
                icon: "error",
                title: "Error",
                text: msg,
                confirmButtonColor: "#4f46e5",
            });
        }
    };

    const handleOpenStowagePlan = (order: any) => {
        if (isEstibadorUser && order && isInAptProcess(order)) {
            Swal.fire({
                icon: "warning",
                title: "Nota de Estiba con VoBo / En Proceso",
                html: `<div class="text-left space-y-2">
                    <p class="font-medium text-slate-800">
                        La orden <b>${order.folio || ""}</b> ya cuenta con <b>VoBo de Supervisión PROAGRO</b> o ya inició la toma de muestras.
                    </p>
                    <p class="text-sm text-slate-600">
                        Solo podrá editar la nota de estiba si Supervisión PROAGRO la libera/elimina primero en Gestión de Proceso de Embarques (APT).
                    </p>
                </div>`,
                confirmButtonColor: "#4f46e5",
            });
            return;
        }
        setActiveStowageOrder(order);
        setIsStowageModalOpen(true);
    };

    const handleOpenSampling = (row: any) => {
        if (row?.stowage_plan?.weight_adjustment_status === "pending" || row?.weight_adjustment_status === "pending") {
            if (isEstibadorUser) {
                Swal.fire({
                    icon: "warning",
                    title: "Acción No Autorizada",
                    text: "El ajuste de peso solo puede realizarlo Control de Almacén, Supervisión PROAGRO o Auxiliar de Supervisión.",
                    confirmButtonColor: "#4f46e5",
                    confirmButtonText: "Entendido",
                });
                return;
            }
            handleDirectReturnToScale(row);
            return;
        }

        const isRowEnvasadoVal = isRowEnvasado(row);

        if (isRowEnvasadoVal && !isStowagePlanCompleted(row)) {
            Swal.fire({
                icon: "warning",
                title: "Paso 1 Requerido: Crear Nota de Estiba",
                html: `<div class="text-left space-y-3">
                    <p class="font-medium text-slate-800">
                        No se pueden tomar las muestras de la orden <b>${row?.folio || ""}</b> porque la <b>Nota de Estiba (GLS-AP-FO-002)</b> aún no ha sido creada.
                    </p>
                    <div class="p-3 bg-amber-50 border border-amber-300 rounded-lg text-amber-900 text-sm">
                        <b>Paso 1:</b> El estibador debe registrar primero la <b>Nota de Estiba a Camión</b>.
                    </div>
                </div>`,
                confirmButtonColor: "#059669",
                confirmButtonText: "Entendido",
            });
            return;
        }

        if (isRowEnvasadoVal && !isVoBoApproved(row)) {
            if (!isEstibadorUser) {
                Swal.fire({
                    icon: "info",
                    title: "Paso 2 Pendiente: Revisión y VoBo",
                    html: `<div class="text-left space-y-3">
                        <p class="font-medium text-slate-800">
                            La Nota de Estiba de la orden <b>${row?.folio || ""}</b> se encuentra en estado <b>"Pendiente de VoBo"</b>.
                        </p>
                        <div class="p-3 bg-emerald-50 border border-emerald-300 rounded-lg text-emerald-900 text-sm">
                            Revise la Nota de Estiba y presione el <b>Botón: VoBo</b> para habilitar la toma de muestras.
                        </div>
                    </div>`,
                    confirmButtonColor: "#16a34a",
                    confirmButtonText: "Entendido",
                });
            } else {
                Swal.fire({
                    icon: "info",
                    title: "Paso 2 Pendiente: En Espera de VoBo",
                    html: `<div class="text-left space-y-3">
                        <p class="font-medium text-slate-800">
                            La Nota de Estiba de la orden <b>${row?.folio || ""}</b> fue enviada a revisión y se encuentra en espera de <b>VoBo por parte de Supervisión PROAGRO</b>.
                        </p>
                        <div class="p-3 bg-amber-50 border border-amber-300 rounded-lg text-amber-900 text-sm">
                            Una vez que el supervisor autorice el VoBo, este botón se habilitará para capturar las muestras de ensacadora.
                        </div>
                    </div>`,
                    confirmButtonColor: "#d97706",
                    confirmButtonText: "Entendido",
                });
            }
            return;
        }

        setActiveSamplingOrder(row);
        setIsSamplingModalOpen(true);
    };

    useEffect(() => {
        const handleStorageChange = () => setSamplingRevision((r) => r + 1);
        window.addEventListener("storage", handleStorageChange);
        return () => window.removeEventListener("storage", handleStorageChange);
    }, []);

    const handleOpenPrintModal = async (itemId: string | number) => {
        try {
            const response = await axios.get(route("documentation.orders.print-data", itemId));
            if (response.data?.order) {
                const orderData = response.data.order;
                setPrintOrderData(orderData);

                // Recuperar muestras almacenadas para esta orden desde base de datos e historial
                const row = history.find((h) => String(h.id) === String(itemId) || String(h.shipment_order_id) === String(itemId));
                let loadedSamples: any[] = Array.isArray(row?.samples) && row.samples.length > 0 
                    ? row.samples 
                    : (Array.isArray(orderData?.samples) && orderData.samples.length > 0 ? orderData.samples : []);

                const orderId = orderData.id || itemId;
                const folio = orderData.folio;
                const orderNum = orderData.order_number;

                const candidateKeys = [
                    `ensacadora_sampling_order_${orderId}`,
                    `ensacadora_sampling_${orderId}`,
                    `envasadora_sampling_order_${orderId}`,
                    `envasadora_sampling_${orderId}`,
                    folio ? `ensacadora_sampling_order_${folio}` : null,
                    folio ? `envasadora_sampling_order_${folio}` : null,
                    orderNum ? `ensacadora_sampling_order_${orderNum}` : null,
                    "ensacadora_sampling_draft_temp",
                ].filter(Boolean) as string[];

                for (const key of candidateKeys) {
                    try {
                        const raw = localStorage.getItem(key);
                        if (raw) {
                            const parsed = JSON.parse(raw);
                            if (Array.isArray(parsed.samples) && parsed.samples.length > loadedSamples.length) {
                                loadedSamples = parsed.samples;
                            }
                        }
                    } catch (e) {}
                }

                if (loadedSamples.length === 0 && orderId) {
                    try {
                        const sampRes = await axios.get(route("documentation.shipment-orders.get-sampling", orderId));
                        if (Array.isArray(sampRes.data?.samples) && sampRes.data.samples.length > 0) {
                            loadedSamples = sampRes.data.samples;
                        }
                    } catch (e) {}
                }

                setPrintSamplesData(loadedSamples);
                setIsPrintModalOpen(true);
            }
        } catch (e) {
            console.error("Error loading print data:", e);
            Swal.fire({
                icon: "error",
                title: "Error",
                text: "No se pudieron cargar los datos del documento.",
                confirmButtonColor: "#4f46e5",
            });
        }
    };

    const handleOpenPrintModalFromSampling = (samples: any[]) => {
        setPrintSamplesData(samples);
        if (activeSamplingOrder) {
            setPrintOrderData(activeSamplingOrder);
        } else if (scannedOrder) {
            setPrintOrderData(scannedOrder);
        }
        setIsPrintModalOpen(true);
    };

    // Table search filter
    const [historySearch, setHistorySearch] = useState("");

    const qrInputRef = useRef<HTMLInputElement>(null);

    const handleSelectWarehouse = (warehouseId: number, cubicleId: number | null = null) => {
        setSelectedWarehouseId(warehouseId);
        setSelectedCubicle((warehouseId === 5 || warehouseId === 4) ? cubicleId : null);
        localStorage.setItem("shipment_process_selected_warehouse", warehouseId.toString());
        if ((warehouseId === 5 || warehouseId === 4) && cubicleId !== null) {
            localStorage.setItem("shipment_process_selected_cubicle", cubicleId.toString());
        } else {
            localStorage.removeItem("shipment_process_selected_cubicle");
        }
        setWarehouse(`Almacen ${warehouseId}`);
        setSelectedLotId("");
    };

    useEffect(() => {
        if (currentStep === 1) {
            setTimeout(() => {
                qrInputRef.current?.focus();
            }, 100);
        }
    }, [currentStep]);

    const refreshHistory = async () => {
        try {
            const response = await axios.get(route("documentation.shipment-orders.loading-history"), {
                params: {
                    is_estibadores: isEstibadorUser ? 1 : 0,
                },
            });
            if (Array.isArray(response.data)) {
                setHistory(response.data);

                // Notificación en tiempo real para Supervisión PROAGRO cuando se bloquea una orden
                if (!isEstibadorUser) {
                    const currentBlocked = response.data.filter((row: any) => Boolean(row.is_sampling_blocked));
                    const currentBlockedIds = new Set(currentBlocked.map((row: any) => String(row.id || row.folio)));

                    const newlyBlocked = currentBlocked.filter(
                        (row: any) => !previousBlockedOrdersRef.current.has(String(row.id || row.folio))
                    );

                    if (newlyBlocked.length > 0) {
                        playAlertSound();
                        const target = newlyBlocked[0];
                        if (!Swal.isVisible()) {
                            Swal.fire({
                                icon: "warning",
                                title: `<span style="color:#b91c1c; font-weight:800; font-size:22px;">⚠️ Muestreo Bloqueado: ${target.folio}</span>`,
                                html: `
                                    <div style="text-align: center; font-size: 14px; line-height: 1.5; color: #1e293b; margin-top: 6px;">
                                        El personal estibador ha registrado un peso fuera de tolerancia en la orden <strong>${target.folio}</strong> y la toma de muestras ha quedado <strong>BLOQUEADA</strong>.
                                    </div>
                                `,
                                showCancelButton: true,
                                confirmButtonText: "Desbloquear",
                                cancelButtonText: "Cerrar",
                                confirmButtonColor: "#e11d48",
                                cancelButtonColor: "#64748b",
                                backdrop: "rgba(15, 23, 42, 0.45)",
                                customClass: { container: "!z-[999999]" }
                            }).then((res) => {
                                if (res.isConfirmed) {
                                    handleRemoteUnlock(target);
                                }
                            });
                        }
                    }

                    previousBlockedOrdersRef.current = currentBlockedIds;
                }
            }
        } catch (error) {
            console.error("Error refreshing loading history:", error);
        }
    };


    const handleSearchOrder = async (query?: string) => {
        const q = (query !== undefined ? query : searchQr).trim();
        if (!q) {
            Swal.fire({
                icon: "warning",
                title: "Folio o QR Requerido",
                text: "Por favor escanee un código QR o escriba el folio de la orden.",
                confirmButtonColor: "#4f46e5",
            });
            return;
        }

        setIsSearchingQr(true);
        try {
            const response = await axios.get(route("documentation.shipment-orders.search-qr"), {
                params: { qr: q },
            });

            if (response.data?.order) {
                const order = response.data.order;
                setScannedOrder(order);
                setSearchQr(order.folio || q);
                if (order.warehouse) {
                    setWarehouse(order.warehouse);
                } else {
                    setWarehouse(`Almacen ${selectedWarehouseId}`);
                }

                const matchedHistory = history.find(
                    (h) => String(h.id) === String(order.id) || h.folio === order.folio || String(h.shipment_order_id) === String(order.id)
                );
                const targetOrder = matchedHistory ? { ...matchedHistory, ...order } : order;

                const isTargetEnvasado = isRowEnvasado(targetOrder);

                // 1. Para Estibadores:
                if (isEstibadorUser) {
                    if (!isTargetEnvasado) {
                        setSearchQr("");
                        setScannedOrder(null);
                        Swal.fire({
                            icon: "info",
                            title: "Orden a Granel",
                            text: `La orden ${targetOrder.folio || ""} es a GRANEL y no pasa por el módulo de estibadores (no se registra estiba).`,
                            confirmButtonColor: "#4f46e5",
                        });
                        return;
                    }

                    // Si la Nota de Estiba ya está creada, abrir directamente la Toma de Muestras
                    if (isStowagePlanCompleted(targetOrder)) {
                        setSearchQr("");
                        setScannedOrder(null);
                        handleOpenSampling(targetOrder);
                        return;
                    }

                    const plan = targetOrder.stowage_plan || {};
                    if (isEstibadorUser && !isVoBoApproved(targetOrder)) {
                        targetOrder.warehouse = null;
                        if (targetOrder.stowage_plan) {
                            targetOrder.stowage_plan.warehouse = null;
                        }
                    }
                    setScannedOrder(targetOrder);
                    if (targetOrder.warehouse) {
                        setWarehouse(targetOrder.warehouse);
                        const whNum = normalizeWarehouseNumber(targetOrder.warehouse);
                        if (whNum) setSelectedWarehouseId(whNum);
                    } else {
                        setWarehouse("");
                    }
                    setSelectedLotId(targetOrder.lot_id ? String(targetOrder.lot_id) : "");
                    if (targetOrder.loading_squad_leader || targetOrder.squad_leader) {
                        setSquadLeader(targetOrder.loading_squad_leader || targetOrder.squad_leader);
                    }
                    let initialAssistant = targetOrder.loading_assistant || "";
                    if (!initialAssistant && Array.isArray(warehouse_bagging_machines)) {
                        const targetWhNum = normalizeWarehouseNumber(targetOrder.warehouse) || selectedWarehouseId;
                        const whAsst = warehouse_bagging_machines.find((c: any) => {
                            const cNum = c.warehouse_number || (c.warehouse && c.warehouse.match(/\d+/) ? parseInt(c.warehouse.match(/\d+/)[0], 10) : null);
                            return cNum === targetWhNum;
                        })?.assistant_name;
                        if (whAsst) initialAssistant = whAsst;
                    }
                    setLoadingAssistant(initialAssistant);
                    setVerifier(plan.verifier || "");
                    setEstibaObservations(plan.comments || "");
                    setAvgUnitWeight(plan.avg_unit_weight !== undefined && plan.avg_unit_weight !== null ? String(plan.avg_unit_weight) : "");

                    if (Array.isArray(plan.stowage_groups) && plan.stowage_groups.length > 0 && plan.stowage_groups[0].count !== undefined) {
                        setStowageGroups(plan.stowage_groups.map((g: any) => ({ count: Number(g.count), sacks: Number(g.sacks) })));
                    } else if (Array.isArray(plan.stowages)) {
                        const reconstructed: Array<{ count: number; sacks: number }> = [];
                        for (const rawVal of plan.stowages) {
                            const n = Number(rawVal);
                            if (rawVal === true || isNaN(n) || n <= 0) continue;
                            if (reconstructed.length > 0 && reconstructed[reconstructed.length - 1].sacks === n) {
                                reconstructed[reconstructed.length - 1].count += 1;
                            } else {
                                reconstructed.push({ count: 1, sacks: n });
                            }
                        }
                        setStowageGroups(reconstructed);
                    } else {
                        setStowageGroups([]);
                    }

                    setCurrentStep(2);
                    return;
                }

                // 2. Si NO es Estibador (Supervisión PROAGRO en Gestión de Proceso de Embarques - APT):
                if (isTargetEnvasado) {
                    setSearchQr("");
                    setScannedOrder(null);
                    if (!isStowagePlanCompleted(targetOrder)) {
                        Swal.fire({
                            icon: "warning",
                            title: "Paso 1 Pendiente: Nota de Estiba",
                            html: `<div class="text-left space-y-3">
                                <p class="font-medium text-slate-800">
                                    La orden <b>${targetOrder.folio || ""}</b> aún no cuenta con la <b>Nota de Estiba (GLS-AP-FO-002)</b> registrada por el personal estibador.
                                </p>
                                <div class="p-3 bg-amber-50 border border-amber-300 rounded-lg text-amber-900 text-sm">
                                    Una vez que el estibador cree la Nota de Estiba, aparecerá en el <b>Historial de Órdenes de Embarque</b> para su revisión y liberación.
                                </div>
                            </div>`,
                            confirmButtonColor: "#4f46e5",
                            confirmButtonText: "Entendido",
                        });
                        return;
                    }

                    // Si ya tiene Nota de Estiba, abrirla para revisión (y filtrar en el historial)
                    setHistorySearch(targetOrder.folio || "");
                    handleOpenStowagePlan(targetOrder);
                    return;
                }

                // 3. Si NO es envasado (a Granel):
                if (response.data?.is_registered) {
                    Swal.fire({
                        icon: "info",
                        title: "Orden Registrada",
                        text: `La orden de embarque ${targetOrder.folio} ya se encuentra registrada en el historial.`,
                        confirmButtonColor: "#4f46e5",
                    });
                    setSearchQr("");
                    setScannedOrder(null);
                    return;
                }

                setCurrentStep(2);
            } else {
                Swal.fire({
                    icon: "warning",
                    title: "Orden no encontrada",
                    text: `No se encontró la orden con el código o folio: ${q}`,
                    confirmButtonColor: "#4f46e5",
                });
            }
        } catch (error: any) {
            const msg = error.response?.data?.error || error.response?.data?.message || "Orden de embarque no encontrada o no válida.";
            Swal.fire({
                icon: error.response?.data?.blocked ? "info" : "warning",
                title: error.response?.data?.blocked ? "Pase a báscula" : "Atención",
                text: msg,
                confirmButtonColor: "#4f46e5",
            });
            setScannedOrder(null);
        } finally {
            setIsSearchingQr(false);
        }
    };

    const handleResetToStep1 = () => {
        setScannedOrder(null);
        setSearchQr("");
        setWarehouse(`Almacen ${selectedWarehouseId}`);
        setStowageCount("");
        setSelectedLotId("");
        setLoadingAssistant("");
        setVerifier("");
        setEstibaObservations("");
        setAvgUnitWeight("");
        setStowageGroups([]);
        setCurrentStep(1);
    };

    const handleSave = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!scannedOrder?.id) {
            Swal.fire({
                icon: "info",
                title: "Orden Requerida",
                text: "Por favor escanea o ingresa el folio de la Orden de Embarque a cargar.",
                confirmButtonColor: "#4f46e5",
            });
            setCurrentStep(1);
            return;
        }

        if (!isEstibadorUser && !selectedLotId) {
            Swal.fire({
                icon: "warning",
                title: "Lote requerido",
                text: "Por favor selecciona el lote que cargará.",
                confirmButtonColor: "#4f46e5",
            });
            return;
        }

        if (isEstibadorUser) {
            const hasLegacyStowages = Array.isArray(scannedOrder?.stowage_plan?.stowages) &&
                scannedOrder.stowage_plan.stowages.some((v: any) => v !== null && v !== undefined && v !== "");
            if (stowageGroups.length === 0 && !hasLegacyStowages) {
                Swal.fire({
                    icon: "warning",
                    title: "Estibas y Sacos requeridos",
                    text: "Por favor agregue al menos un grupo de estibas y número de sacos usando el botón (+).",
                    confirmButtonColor: "#4f46e5",
                });
                return;
            }

            if (expectedSacksForOrder > 0 && stowageGroups.length > 0 && totalSacksCaptured !== expectedSacksForOrder) {
                const diff = expectedSacksForOrder - totalSacksCaptured;
                Swal.fire({
                    icon: "warning",
                    title: diff > 0 ? "Sacos Incompletos" : "Exceso de Sacos",
                    html: diff > 0
                        ? `Ha capturado <b>${totalSacksCaptured} sacos</b>, pero la orden tiene programados <b>${expectedSacksForOrder} sacos</b> (${scannedOrder?.programmed_tons || ""} TM).<br/><br/>Faltan <b>${diff} sacos</b> por asignar en las estibas.`
                        : `Ha capturado <b>${totalSacksCaptured} sacos</b>, lo cual excede los <b>${expectedSacksForOrder} sacos</b> programados para la orden (${scannedOrder?.programmed_tons || ""} TM) por <b>${Math.abs(diff)} sacos</b>.`,
                    confirmButtonColor: "#4f46e5",
                });
                return;
            }
        }

        setIsSaving(true);

        try {
            if (isEstibadorUser) {
                const stowagesArray = stowageGroups.length > 0
                    ? buildStowagesArray(stowageGroups)
                    : (scannedOrder?.stowage_plan?.stowages || Array(24).fill(null));
                const usedCount = stowageGroups.length > 0
                    ? totalEstibasCaptured
                    : stowagesArray.filter((v: any) => v !== null && v !== undefined && v !== "").length;
                const existingPlan = scannedOrder?.stowage_plan || {};
                const nowTime = new Date().toLocaleTimeString("es-MX", {
                    hour: "2-digit",
                    minute: "2-digit",
                });

                const stowagePlanPayload = {
                    ...existingPlan,
                    shift: existingPlan.shift || "1",
                    hour: existingPlan.hour || nowTime,
                    supervisor: loadingAssistant || existingPlan.supervisor || currentUserName || "",
                    stowages: stowagesArray,
                    stowage_groups: stowageGroups.length > 0 ? stowageGroups : (existingPlan.stowage_groups || null),
                    verifier: verifier || "",
                    comments: estibaObservations,
                    avg_unit_weight: existingPlan.avg_unit_weight || null,
                    net_weight: existingPlan.net_weight || null,
                    warehouse: scannedOrder?.warehouse || null,
                };

                const response = await axios.post(route("documentation.shipment-orders.save-loading"), {
                    shipment_order_id: scannedOrder.id,
                    lot_id: selectedLotId || null,
                    warehouse: scannedOrder?.warehouse || null,
                    squad_leader: squadLeader || null,
                    loading_assistant: loadingAssistant || null,
                    stowage_count: usedCount || null,
                    from_estibadores: true,
                    stowage_plan: stowagePlanPayload,
                });

                const savedOrder = {
                    ...scannedOrder,
                    ...(response.data?.order || {}),
                    warehouse: null,
                    lot_id: null,
                    stowage_plan: {
                        ...stowagePlanPayload,
                        warehouse: null,
                        lot_id: null,
                    },
                    stowage_count: usedCount || scannedOrder.stowage_count || null,
                    loading_squad_leader: squadLeader || null,
                    loading_assistant: loadingAssistant || null,
                    is_in_apt: false,
                };

                handleResetToStep1();
                setActiveStowageOrder(savedOrder);
                setIsStowageModalOpen(true);
                await refreshHistory();
                return;
            }

            const response = await axios.post(route("documentation.shipment-orders.save-loading"), {
                shipment_order_id: scannedOrder.id,
                lot_id: selectedLotId,
                warehouse: warehouse || `Almacen ${selectedWarehouseId}`,
                squad_leader: isEnvasado ? (squadLeader || null) : null,
                loading_assistant: isEnvasado ? (loadingAssistant || null) : null,
                stowage_count: stowageCount ? parseInt(stowageCount, 10) : null,
            });

            const savedOrder = {
                ...scannedOrder,
                ...(response.data?.order || {}),
                stowage_count: stowageCount ? parseInt(stowageCount, 10) : (scannedOrder.stowage_count || null),
            };

            if (isEnvasado) {
                if (isStowagePlanCompleted(savedOrder)) {
                    // Open the Sampling Modal (Estibas y gráfica)
                    setActiveSamplingOrder(savedOrder);
                    setPrintOrderData(savedOrder);
                    setIsSamplingModalOpen(true);
                } else {
                    Swal.fire({
                        icon: "warning",
                        title: "Embarque Iniciado - Candado Activo",
                        html: `<div class="text-left space-y-2">
                            <p class="font-medium text-slate-800">La orden <b>${savedOrder.folio || ""}</b> se ha registrado correctamente.</p>
                            <div class="p-3 bg-amber-50 border border-amber-300 rounded-lg text-amber-900 text-sm">
                                <b>Candado de seguridad:</b> El usuario <b>Estibador</b> debe registrar y guardar primero la <b>Nota de Estiba (GLS-AP-FO-002)</b>.
                            </div>
                            <p class="text-xs text-slate-600">
                                Mientras el estibador no guarde la nota de estiba, no se pueden tomar las muestras de ensacadora. Una vez que el estibador guarde la nota de estiba, al escanear el código QR se habilitará automáticamente la toma de muestras.
                            </p>
                        </div>`,
                        confirmButtonColor: "#059669",
                        confirmButtonText: "Entendido",
                    });
                }
            } else {
                setShowSuccessModal(true);
            }

            // Refresh list & reset to step 1
            setScannedOrder(null);
            setSearchQr("");
            setStowageCount("");
            setSelectedLotId("");
            setLoadingAssistant("");
            setCurrentStep(1);
            await refreshHistory();
        } catch (error: any) {
            const msg =
                error.response?.data?.message ||
                error.response?.data?.errors?.squad_leader?.[0] ||
                "Error al guardar el embarque.";
            Swal.fire({
                icon: msg.includes("debe pasar a Bascula") ? "info" : "error",
                title: msg.includes("debe pasar a Bascula") ? "Pase a báscula" : "Error al guardar",
                text: msg,
                confirmButtonColor: "#4f46e5",
            });
        } finally {
            setIsSaving(false);
        }
    };

    const handleFinish = async (id: string, folio: string) => {
        const targetRow = history.find((h) => String(h.id) === String(id));
        if (targetRow) {
            if (targetRow.is_sampling_blocked) {
                Swal.fire({
                    icon: "error",
                    title: "Autorización de Desbloqueo Pendiente",
                    html: `No se puede liberar la toma de muestras de la orden <b>${folio}</b> porque existe una autorización de desbloqueo pendiente por peso fuera del límite.<br/><br/>Autorice primero el desbloqueo en el control de muestreo.`,
                    confirmButtonColor: "#dc2626",
                    confirmButtonText: "Entendido",
                });
                return;
            }
            const status = getOrderSamplingStatus(targetRow);
            if (status.isEnvasado && !status.isCompleted) {
                Swal.fire({
                    icon: "warning",
                    title: "Toma de Muestras Incompleta",
                    html: `No se puede liberar la toma de muestras de la orden <b>${folio}</b> porque ambas ensacadoras deben completar su cantidad requerida:<br/><br/>• <b>Ensacadora 1:</b> ${status.env1Count} de ${status.targetPerEnsacadora} muestras<br/>• <b>Ensacadora 2:</b> ${status.env2Count} de ${status.targetPerEnsacadora} muestras<br/>• <b>Total Unidad:</b> ${status.samplesCount} de ${status.targetSamples} muestras`,
                    confirmButtonColor: "#4f46e5",
                    confirmButtonText: "Entendido",
                });
                return;
            }
        }

        let adjustmentObservation = "";
        const isWeightAdjustmentPending = targetRow?.stowage_plan?.weight_adjustment_status === "pending";

        if (isWeightAdjustmentPending) {
            const { value: obs, isConfirmed } = await Swal.fire({
                title: "Regresar Unidad a Báscula (Verificación de Peso)",
                html: `
                    <div style="text-align: left; font-size: 0.88rem;">
                        <p style="margin-bottom: 0.6rem; color: #374151;">
                            La orden <b>${folio}</b> fue regresada de báscula por ajuste de peso.<br/>
                            ¿Desea dar por finalizado el ajuste y regresar la unidad a báscula para su verificación?
                        </p>
                        <div style="background-color: #fef3c7; border: 1px solid #fde68a; border-radius: 0.6rem; padding: 0.6rem; font-family: monospace; font-size: 0.82rem; line-height: 1.4; color: #78350f; margin-bottom: 0.75rem;">
                            <div><b>Motivo Báscula:</b> ${targetRow?.stowage_plan?.weight_adjustment_notes || "Ajuste de peso requerido"}</div>
                            ${targetRow?.stowage_plan?.adjustment ? `<div><b>Ajuste en Estiba:</b> ${targetRow.stowage_plan.adjustment} sacos</div>` : ""}
                        </div>
                        <label style="display: block; font-weight: bold; font-size: 0.82rem; margin-bottom: 0.3rem; color: #1f2937;">
                            Observación para Incidencias (Obligatorio):
                        </label>
                        <textarea id="adjustment_finish_notes" class="swal2-textarea" style="margin: 0; width: 100%; box-sizing: border-box; font-size: 0.85rem; border-radius: 0.5rem; height: 80px;"></textarea>
                    </div>
                `,
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "✓ Finalizar y Enviar a Báscula",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#16a34a",
                cancelButtonColor: "#6b7280",
                customClass: { container: "!z-[999999]" },
                preConfirm: () => {
                    const text = (document.getElementById("adjustment_finish_notes") as HTMLTextAreaElement)?.value?.trim();
                    if (!text) {
                        Swal.showValidationMessage("Debe ingresar la observación para incidencias.");
                        return false;
                    }
                    return text;
                }
            });

            if (!isConfirmed) return;
            adjustmentObservation = obs;
        } else {
            const isEnvasadoRow = targetRow ? isRowEnvasado(targetRow) : false;
            const result = await Swal.fire({
                title: isEnvasadoRow ? "¿Liberar Toma de Muestras?" : "¿Finalizar orden?",
                html: isEnvasadoRow
                    ? `¿Confirmas la <b>liberación de la toma de muestras</b> de la orden <b>${folio || ""}</b> (Paso 4) para finalizar el proceso y habilitar el destare en báscula?`
                    : `¿Estás seguro que quieres finalizar esta orden de embarque ${folio ? `(${folio})` : ""}?`,
                icon: "question",
                showCancelButton: true,
                confirmButtonText: isEnvasadoRow ? "✓ Sí, liberar toma de muestras" : "Sí, finalizar",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#16a34a",
                cancelButtonColor: "#6b7280",
                customClass: { container: "!z-[999999]" },
            });

            if (!result.isConfirmed) return;
        }

        try {
            await axios.patch(route("documentation.shipment-orders.finish-loading", id), {
                weight_adjustment_observation: adjustmentObservation || undefined,
            });
            setIsSamplingModalOpen(false);
            await refreshHistory();
            await refreshIncidents();
            Swal.fire({
                icon: "success",
                title: isWeightAdjustmentPending
                    ? "¡Ajuste Finalizado y Enviado a Báscula!"
                    : (targetRow && isRowEnvasado(targetRow) ? "¡Toma de Muestras Liberada!" : "Orden Finalizada"),
                text: isWeightAdjustmentPending
                    ? `La orden ${folio} regresa a báscula para verificar peso. Se ha registrado la observación en Incidencias.`
                    : (targetRow && isRowEnvasado(targetRow)
                        ? `La toma de muestras de la orden ${folio} ha sido liberada y el proceso ha finalizado correctamente.`
                        : `La orden ${folio} ha sido finalizada correctamente.`),
                timer: 2600,
                showConfirmButton: false,
            });
        } catch (error: any) {
            Swal.fire({
                icon: "error",
                title: "Error",
                text: error.response?.data?.message || "No se pudo liberar/finalizar la orden.",
                confirmButtonColor: "#4f46e5",
            });
        }
    };

    const handleDelete = async (id: string, folio: string) => {
        const targetRow = history.find((h) => String(h.id) === String(id) || h.folio === folio);
        if (isEstibadorUser && targetRow && isInAptProcess(targetRow)) {
            Swal.fire({
                icon: "warning",
                title: "Acción Bloqueada",
                html: `<div class="text-left space-y-2">
                    <p class="font-medium text-slate-800">
                        La orden <b>${folio}</b> se encuentra actualmente en proceso en <b>Gestión de Proceso de Embarques (APT)</b>.
                    </p>
                    <p class="text-sm text-slate-600">
                        Solo podrá <b>eliminar</b> la nota de estiba siempre y cuando en APT la hayan eliminado primero del proceso.
                    </p>
                </div>`,
                confirmButtonColor: "#4f46e5",
            });
            return;
        }

        const titleText = isEstibadorUser ? "¿Eliminar Nota de Estiba?" : "¿Eliminar del historial?";
        const bodyText = isEstibadorUser
            ? `¿Estás seguro de eliminar la nota de estiba de la orden ${folio}? Esto te permitirá volver a escanearla y realizar una nueva nota si te equivocaste.`
            : `¿Estás seguro de eliminar la orden ${folio} del historial de carga?`;

        const result = await Swal.fire({
            title: titleText,
            text: bodyText,
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#991b1b",
            cancelButtonColor: "#64748b",
            confirmButtonText: "Sí, eliminar",
            cancelButtonText: "Cancelar",
        });

        if (result.isConfirmed) {
            try {
                await axios.delete(route("documentation.shipment-orders.delete-loading", id), {
                    params: {
                        is_estibadores: isEstibadorUser ? 1 : 0,
                    },
                });
                setHistory((prev) =>
                    prev.filter(
                        (item) =>
                            String(item.id) !== String(id) &&
                            String(item.shipment_order_id) !== String(id) &&
                            item.folio !== folio
                    )
                );
                await refreshHistory();
                Swal.fire({
                    icon: "success",
                    title: "Eliminado",
                    text: isEstibadorUser ? "Nota de estiba eliminada. Ya puedes volver a escanearla para realizar una nueva." : "El registro ha sido eliminado del historial.",
                    timer: 2000,
                    showConfirmButton: false,
                });
            } catch (error: any) {
                Swal.fire({
                    icon: "error",
                    title: "Error",
                    text: error.response?.data?.message || "No se pudo eliminar el registro.",
                    confirmButtonColor: "#4f46e5",
                });
            }
        }
    };

    const filteredHistory = history.filter((item) => {
        // En el módulo de Gestión de Embarques (APT), la orden solo debe aparecer si ya fue guardada y asignada para muestreo/carga
        if (!isEstibadorUser && !item.lot_id && !item.history_id) {
            return false;
        }

        // Para el módulo de Estibadores: mostrar órdenes con nota de estiba guardada o productos envasados (excluyendo granel)
        if (isEstibadorUser) {
            const pres = (item.presentation || "").toString().toUpperCase();
            if (pres.includes("GRANEL") && !pres.includes("ENVASADO")) {
                return false;
            }
            const hasStowage = Boolean(
                item.stowage_plan ||
                item.stowage_plan_status === "completed" ||
                item.stowage_plan_saved_at
            );
            if (!hasStowage && !isRowEnvasado(item)) {
                return false;
            }
        }

        // Warehouse filter (si tuvo cambio de lote/almacén, mostrar la orden en los almacenes asignados: 1ro, 2do y 3ro)
        const itemWhNum = normalizeWarehouseNumber(item.warehouse);
        const firstWhNum = normalizeWarehouseNumber(item.first_warehouse || item.stowage_plan?.first_warehouse);
        const secondWhNum = normalizeWarehouseNumber(item.second_warehouse || item.stowage_plan?.second_warehouse || item.warehouse);
        const thirdWhNum = normalizeWarehouseNumber(item.third_warehouse || item.stowage_plan?.third_warehouse);
        const matchesCurrentWh =
            itemWhNum === null ||
            itemWhNum === selectedWarehouseId ||
            (firstWhNum !== null && firstWhNum === selectedWarehouseId) ||
            (secondWhNum !== null && secondWhNum === selectedWarehouseId) ||
            (thirdWhNum !== null && thirdWhNum === selectedWarehouseId);
        if (!matchesCurrentWh) {
            return false;
        }

        // Extra check: if lot_folio explicitly specifies APT{X}, it must match the selected warehouse (or first/second lot's warehouse)
        if (item.lot_folio) {
            const matchApt = item.lot_folio.match(/APT(\d+)/i);
            const firstLotStr = String(item.first_lot_folio || item.stowage_plan?.first_lot_folio || "");
            const secondLotStr = String(item.second_lot_folio || item.stowage_plan?.second_lot_folio || "");
            const matchFirstApt = firstLotStr.match(/APT(\d+)/i);
            const matchSecondApt = secondLotStr.match(/APT(\d+)/i);
            const matchesCurrentLotWh = !matchApt || parseInt(matchApt[1], 10) === selectedWarehouseId;
            const matchesFirstLotWh = matchFirstApt && parseInt(matchFirstApt[1], 10) === selectedWarehouseId;
            const matchesSecondLotWh = matchSecondApt && parseInt(matchSecondApt[1], 10) === selectedWarehouseId;
            if (!matchesCurrentLotWh && !matchesFirstLotWh && !matchesSecondLotWh && firstWhNum !== selectedWarehouseId && secondWhNum !== selectedWarehouseId) {
                return false;
            }
        }

        // Cubicle filter (Almacén 5 specific cubicle)
        if (selectedWarehouseId === 5 && selectedCubicle !== null) {
            const itemCubNum = normalizeCubicleNumber(item.cubicle);
            if (itemCubNum !== null && itemCubNum !== selectedCubicle) {
                return false;
            }
        }

        // Search text filter
        if (!historySearch.trim()) return true;
        const q = historySearch.toLowerCase();
        return (
            item.folio.toLowerCase().includes(q) ||
            (item.lot_folio && item.lot_folio.toLowerCase().includes(q)) ||
            (item.first_lot_folio && item.first_lot_folio.toLowerCase().includes(q)) ||
            item.operator.toLowerCase().includes(q) ||
            item.squad_leader.toLowerCase().includes(q) ||
            item.product.toLowerCase().includes(q) ||
            item.plates.toLowerCase().includes(q) ||
            (item.warehouse && item.warehouse.toLowerCase().includes(q)) ||
            (item.first_warehouse && item.first_warehouse.toLowerCase().includes(q))
        );
    });

    const [historyPage, setHistoryPage] = useState(1);
    const historyPageSize = 10;
    const historyTotalPages = Math.max(1, Math.ceil(filteredHistory.length / historyPageSize));
    const safeHistoryPage = Math.min(historyPage, historyTotalPages);
    const paginatedHistory = filteredHistory.slice(
        (safeHistoryPage - 1) * historyPageSize,
        safeHistoryPage * historyPageSize
    );

    useEffect(() => {
        setHistoryPage(1);
    }, [historySearch, selectedWarehouseId, selectedCubicle]);

    const visibleHistoryPages = (() => {
        if (historyTotalPages <= 7) return Array.from({ length: historyTotalPages }, (_, i) => i + 1);
        const pages: (number | "...")[] = [1];
        if (safeHistoryPage > 3) pages.push("...");
        const start = Math.max(2, safeHistoryPage - 1);
        const end = Math.min(historyTotalPages - 1, safeHistoryPage + 1);
        for (let p = start; p <= end; p++) pages.push(p);
        if (safeHistoryPage < historyTotalPages - 2) pages.push("...");
        pages.push(historyTotalPages);
        return pages;
    })();

    const currentUserName = auth?.user?.name || auth?.user?.username || "admin";

    const pageTitle = isEstibadorUser ? "Módulo de Estibadores" : "Gestión de proceso de embarques";
    const pageSubtitle = isEstibadorUser
        ? "Elaboración y edición de Nota de Estiba a Camión (GLS-AP-FO-002)."
        : "Registro, control y seguimiento de órdenes de embarque en tiempo real.";

    return (
        <DashboardLayout user={auth.user} header={pageTitle}>
            <Head title={pageTitle} />

            <div className="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                {/* Back Link & Header with Active Warehouse Indicator */}
                {(!isEstibadorUser || estibadoresTab === "nota_estiba") && (
                    <div className="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div>
                            {!isEstibadorUser && (
                                <Link
                                    href={route("apt.production")}
                                    className="inline-flex items-center text-gray-500 hover:text-indigo-600 transition-colors bg-white px-3.5 py-2 rounded-xl border border-gray-200 shadow-sm text-sm font-semibold"
                                >
                                    <ArrowLeft className="w-4 h-4 mr-1.5 text-gray-500" />
                                    Volver a Gestión de almacenes
                                </Link>
                            )}
                        </div>

                        {/* Active Warehouse Indicator Badge (Solo en proceso regular o dentro de la tarjeta Nota de Estiba) */}
                        {(!isEstibadorUser || estibadoresTab === "nota_estiba") && (
                            <button
                                type="button"
                                onClick={() => setIsWarehouseModalOpen(true)}
                                className="flex items-center gap-3 px-5 py-3 bg-white border-2 border-indigo-100 hover:border-indigo-300 rounded-2xl shadow-sm hover:shadow-md transition-all duration-200 group relative cursor-pointer active:scale-95"
                                title="Cambiar almacén activo"
                            >
                                <div className="p-2.5 rounded-xl bg-indigo-600 text-white shadow-md shadow-indigo-200 group-hover:scale-105 transition-transform">
                                    <Warehouse className="w-5 h-5" />
                                </div>
                                <div className="text-left">
                                    <div className="text-[10px] font-black text-indigo-400 uppercase tracking-widest leading-none mb-1 group-hover:text-indigo-600 transition-colors">
                                        Almacén Activo
                                    </div>
                                    <div className="text-sm font-black text-gray-800 leading-none flex items-center gap-2">
                                        <span className="text-indigo-600 text-lg font-black">
                                            ALMACÉN 0{selectedWarehouseId}
                                        </span>
                                        {selectedWarehouseId === 5 && (
                                            <span className="text-[11px] px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 font-bold border border-indigo-200">
                                                {selectedCubicle ? `Cub. 0${selectedCubicle}` : "Todos los cubículos"}
                                            </span>
                                        )}
                                    </div>
                                </div>
                                <div className="ml-2 p-1.5 bg-gray-50 rounded-lg text-gray-400 group-hover:bg-indigo-50 group-hover:text-indigo-600 transition-colors border border-gray-100">
                                    <Settings className="w-4 h-4" />
                                </div>
                            </button>
                        )}
                    </div>
                )}

                {/* Submódulos para Estibadores (Menú de Tarjetas) */}
                {isEstibadorUser && estibadoresTab === "menu" && (
                    <div className={`grid grid-cols-1 ${isEstibadorRole ? "max-w-md" : "md:grid-cols-2 max-w-4xl"} gap-8 my-8 mx-auto animate-fade-in`}>
                        {/* Tarjeta 1: Nota de Estiba */}
                        <div
                            onClick={() => setEstibadoresTab("nota_estiba")}
                            className="group bg-white rounded-2xl shadow-sm hover:shadow-xl border-2 border-transparent hover:border-emerald-500 p-8 sm:p-10 flex flex-col items-center justify-center text-center transition-all duration-300 cursor-pointer active:scale-95"
                        >
                            <div className="w-20 h-20 rounded-full flex items-center justify-center mb-6 bg-emerald-50 text-emerald-600 group-hover:scale-110 transition-transform shadow-xs">
                                <FileText className="w-10 h-10" />
                            </div>
                            <h3 className="text-xl font-black text-gray-900 group-hover:text-emerald-700 transition-colors">
                                Nota de Estiba
                            </h3>
                            <p className="text-gray-500 mt-2 text-xs sm:text-sm max-w-xs leading-relaxed">
                                Elaboración, escaneo por código QR
                            </p>
                        </div>

                        {/* Tarjeta 2: Asignación de Auxiliar a Tolva (oculta para rol Estibador) */}
                        {!isEstibadorRole && (
                            <div
                                onClick={() => setEstibadoresTab("asignacion")}
                                className="group bg-white rounded-2xl shadow-sm hover:shadow-xl border-2 border-transparent hover:border-indigo-500 p-8 sm:p-10 flex flex-col items-center justify-center text-center transition-all duration-300 cursor-pointer active:scale-95"
                            >
                                <div className="w-20 h-20 rounded-full flex items-center justify-center mb-6 bg-indigo-50 text-indigo-600 group-hover:scale-110 transition-transform shadow-xs">
                                    <UserCheck className="w-10 h-10" />
                                </div>
                                <h3 className="text-xl font-black text-gray-900 group-hover:text-indigo-700 transition-colors">
                                    Asignación de Auxiliar a Tolva
                                </h3>
                                <p className="text-gray-500 mt-2 text-xs sm:text-sm max-w-xs leading-relaxed">
                                    Asignación y control de auxiliares de carga responsables en cada tolva y línea de envasado.
                                </p>
                            </div>
                        )}
                    </div>
                )}

                {/* Barra de navegación interna cuando se está dentro de un submódulo de Estibadores */}
                {isEstibadorUser && estibadoresTab !== "menu" && (
                    <div className="mb-6 flex items-center bg-white p-3 rounded-2xl border border-gray-200/80 shadow-2xs animate-fade-in">
                        <button
                            type="button"
                            onClick={() => setEstibadoresTab("menu")}
                            className="inline-flex items-center text-xs font-bold text-gray-700 hover:text-indigo-700 bg-gray-50 hover:bg-gray-100 px-3 py-1.5 rounded-xl border border-gray-200 shadow-2xs transition-colors cursor-pointer"
                        >
                            <ArrowLeft className="w-3.5 h-3.5 mr-1 text-gray-500" />
                            Volver al menú de estibadores
                        </button>
                    </div>
                )}

                {/* Submódulo: Asignación de Auxiliar a Tolva */}
                {isEstibadorUser && !isEstibadorRole && estibadoresTab === "asignacion" && (
                    <TolvaAssistantManager
                        warehouseBaggingMachines={warehouse_bagging_machines || []}
                        assistants={assistants || []}
                        packagingEquipments={packaging_equipments || []}
                        onBackToMenu={() => setEstibadoresTab("menu")}
                    />
                )}

                {/* Tabs Navigation (Gestión de Órdenes de Embarque vs Incidencias) */}
                {!isEstibadorUser && (
                    <div className="mb-6 bg-white rounded-2xl border border-gray-200 flex justify-center overflow-x-auto shadow-xs">
                        <button
                            type="button"
                            onClick={() => setIsIncidentsOpen(false)}
                            className={`flex items-center px-4 sm:px-8 py-3.5 sm:py-5 font-bold text-xs sm:text-sm uppercase tracking-wider transition-all border-b-4 cursor-pointer whitespace-nowrap ${
                                !isIncidentsOpen
                                    ? "border-indigo-600 text-indigo-700 bg-indigo-50/50"
                                    : "border-transparent text-gray-500 hover:text-gray-700 hover:bg-gray-50"
                            }`}
                        >
                            <Truck className={`w-5 h-5 mr-2 shrink-0 ${!isIncidentsOpen ? "text-indigo-600" : "text-gray-400"}`} />
                            Gestión de Órdenes de Embarque
                        </button>
                        <button
                            type="button"
                            onClick={() => setIsIncidentsOpen(true)}
                            className={`flex items-center px-4 sm:px-8 py-3.5 sm:py-5 font-bold text-xs sm:text-sm uppercase tracking-wider transition-all border-b-4 cursor-pointer whitespace-nowrap ${
                                isIncidentsOpen
                                    ? "border-indigo-600 text-indigo-700 bg-indigo-50/50"
                                    : "border-transparent text-gray-500 hover:text-gray-700 hover:bg-gray-50"
                            }`}
                        >
                            <AlertTriangle className={`w-5 h-5 mr-2 shrink-0 ${isIncidentsOpen ? "text-amber-500" : "text-gray-400"}`} />
                            Incidencias
                            {incidents.length > 0 && (
                                <span
                                    className={`ml-2 py-0.5 px-2.5 rounded-full text-xs font-bold ${
                                        isIncidentsOpen ? "bg-indigo-600 text-white" : "bg-amber-100 text-amber-800"
                                    }`}
                                >
                                    {incidents.length}
                                </span>
                            )}
                        </button>
                    </div>
                )}

                {/* Vista Standalone de Incidencias cuando está activa la pestaña de Incidencias */}
                {isIncidentsOpen && !isEstibadorUser && (
                    <div className="bg-white rounded-2xl shadow-xl border border-gray-100 p-6 md:p-8 mb-8 animate-fade-in">
                        <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-6">
                            <div className="flex items-center gap-3">
                                <div className="p-2.5 bg-amber-500 text-white rounded-xl shadow-sm">
                                    <AlertTriangle className="w-5 h-5" />
                                </div>
                                <div>
                                    <h4 className="text-base font-black text-amber-950 flex items-center gap-2">
                                        <span>Registro de Incidencias de Muestreo</span>
                                        <span className="text-xs bg-amber-200 text-amber-900 px-2 py-0.5 rounded-full font-bold">
                                            {filteredIncidents.length} {filteredIncidents.length === 1 ? "registro" : "registros"}
                                        </span>
                                    </h4>
                                    <p className="text-xs text-amber-800">
                                        Historial de desbloqueos autorizados por el Jefe de Almacén tras registrar 3 pesos consecutivos fuera de tolerancia.
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 w-full sm:w-auto">
                                <div className="relative flex-1 sm:w-64">
                                    <Search className="w-4 h-4 text-amber-600 absolute left-3 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        value={incidentsSearch}
                                        onChange={(e) => setIncidentsSearch(e.target.value)}
                                        placeholder="Filtrar por orden, jefe o auxiliar..."
                                        className="w-full pl-9 pr-3 py-1.5 rounded-xl border border-amber-200 bg-white text-xs font-medium focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs"
                                    />
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setIsIncidentsReportOpen(true)}
                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-black uppercase tracking-wide transition shadow-2xs cursor-pointer whitespace-nowrap"
                                    title="Reporte de incidencias por fecha y almacén"
                                >
                                    <FileText className="w-4 h-4" />
                                    <span>Reportes</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={refreshIncidents}
                                    className="p-1.5 bg-white hover:bg-amber-100 text-amber-700 border border-amber-200 rounded-xl transition shadow-2xs cursor-pointer"
                                    title="Actualizar tabla de incidencias"
                                >
                                    <RotateCcw className="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        {/* Tabla de Incidencias */}
                        <div className="overflow-x-auto rounded-xl border border-amber-200 bg-white shadow-sm">
                            <table className="w-full min-w-[700px] text-left text-xs border-collapse">
                                <thead>
                                    <tr className="bg-amber-100/80 border-b border-amber-200 text-amber-950 font-bold uppercase tracking-wider text-[11px]">
                                        <th className="py-2.5 px-3">Folio Orden</th>
                                        <th className="py-2.5 px-3">Almacén</th>
                                        <th className="py-2.5 px-3">Quién Desbloqueó</th>
                                        <th className="py-2.5 px-3">Fecha y Hora</th>
                                        <th className="py-2.5 px-3 text-center">Veces Desbloqueado</th>
                                        <th className="py-2.5 px-3">Auxiliar de Muestras</th>
                                        <th className="py-2.5 px-3">Motivo / Detalle</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-amber-100 font-medium text-slate-700">
                                    {filteredIncidents.length > 0 ? (
                                        filteredIncidents.map((inc: any) => (
                                            <tr key={inc.id} className="hover:bg-amber-50/50 transition-colors">
                                                <td className="py-2.5 px-3 font-mono font-bold text-indigo-950 whitespace-nowrap">
                                                    <span className="bg-indigo-50 text-indigo-700 border border-indigo-200 px-2 py-0.5 rounded-md">
                                                        {inc.order_folio || "N/A"}
                                                    </span>
                                                </td>
                                                <td className="py-2.5 px-3 whitespace-nowrap">
                                                    <span className="font-semibold text-slate-800">
                                                        {inc.warehouse || "Almacén"}
                                                    </span>
                                                </td>
                                                <td className="py-2.5 px-3 whitespace-nowrap">
                                                    <div className="flex items-center gap-1.5 font-bold text-slate-900">
                                                        <UserCheck className="w-3.5 h-3.5 text-emerald-600" />
                                                        <span>{inc.unlocked_by_name || "Jefe de Almacén"}</span>
                                                    </div>
                                                </td>
                                                <td className="py-2.5 px-3 whitespace-nowrap font-mono text-slate-600">
                                                    <div className="flex items-center gap-1">
                                                        <Clock className="w-3.5 h-3.5 text-slate-400" />
                                                        <span>
                                                            {inc.unlocked_at_formatted ||
                                                                (inc.unlocked_at
                                                                    ? new Date(inc.unlocked_at).toLocaleString("es-MX")
                                                                    : "N/A")}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td className="py-2.5 px-3 text-center whitespace-nowrap">
                                                    <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-black bg-rose-100 text-rose-800 border border-rose-200">
                                                        {inc.unlock_count || 1} {Number(inc.unlock_count) === 1 ? "vez" : "veces"} (Desbloqueo #{inc.unlock_count || 1})
                                                    </span>
                                                </td>
                                                <td className="py-2.5 px-3 whitespace-nowrap">
                                                    <div className="flex items-center gap-1.5 font-semibold text-indigo-900">
                                                        <User className="w-3.5 h-3.5 text-indigo-500" />
                                                        <span>{inc.assistant_name || "No asignado"}</span>
                                                    </div>
                                                </td>
                                                <td className="py-2.5 px-3 text-slate-600 max-w-xs truncate" title={inc.reason}>
                                                    {inc.reason || "3 pesos consecutivos fuera de tolerancia"}
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan={7} className="py-8 px-4 text-center text-slate-400">
                                                <AlertTriangle className="w-8 h-8 mx-auto text-amber-300 mb-1" />
                                                <p className="font-medium text-slate-600">
                                                    No hay incidencias registradas {incidentsSearch ? "con ese criterio" : "en este momento"}.
                                                </p>
                                                <p className="text-[11px] text-slate-400 mt-0.5">
                                                    Las incidencias se generan automáticamente cuando el Jefe de Almacén autoriza y desbloquea la toma de muestras.
                                                </p>
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {/* Modal Reporte de Incidencias */}
                        {isIncidentsReportOpen && (
                            <div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-4 print:static print:bg-white print:p-0">
                                <div className="bg-white rounded-2xl shadow-2xl w-full max-w-6xl max-h-[90vh] flex flex-col print:shadow-none print:max-h-none print:max-w-none">
                                    <div className="flex items-center justify-between px-6 py-4 border-b border-gray-100 print:hidden">
                                        <h4 className="text-base font-black text-amber-950 flex items-center gap-2">
                                            <FileText className="w-5 h-5 text-amber-500" />
                                            Reporte de Incidencias de Muestreo
                                        </h4>
                                        <button
                                            type="button"
                                            onClick={() => setIsIncidentsReportOpen(false)}
                                            className="p-1.5 rounded-lg hover:bg-gray-100 text-gray-500 cursor-pointer"
                                        >
                                            <X className="w-5 h-5" />
                                        </button>
                                    </div>

                                    <div className="flex flex-wrap items-end gap-3 px-6 py-4 border-b border-gray-100 bg-amber-50/50 print:hidden">
                                        <div>
                                            <label className="block text-[10px] font-black uppercase text-slate-500 mb-1">Fecha inicial</label>
                                            <input
                                                type="date"
                                                value={reportStart}
                                                onChange={(e) => setReportStart(e.target.value)}
                                                className="rounded-xl border border-amber-200 text-xs font-bold py-1.5 px-3 focus:border-amber-500 focus:ring-0"
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-black uppercase text-slate-500 mb-1">Fecha final</label>
                                            <input
                                                type="date"
                                                value={reportEnd}
                                                onChange={(e) => setReportEnd(e.target.value)}
                                                className="rounded-xl border border-amber-200 text-xs font-bold py-1.5 px-3 focus:border-amber-500 focus:ring-0"
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-black uppercase text-slate-500 mb-1">Almacén</label>
                                            <select
                                                value={reportWarehouse}
                                                onChange={(e) => setReportWarehouse(e.target.value)}
                                                className="rounded-xl border border-amber-200 text-xs font-bold py-1.5 px-3 pr-8 focus:border-amber-500 focus:ring-0"
                                            >
                                                <option value="">Todos los almacenes</option>
                                                {reportWarehouses.map((w) => (
                                                    <option key={w} value={w}>
                                                        {w}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={fetchIncidentsReport}
                                            className="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-black uppercase cursor-pointer"
                                        >
                                            {reportLoading ? "Buscando..." : "Filtrar"}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={printIncidentsReport}
                                            className="px-4 py-2 bg-red-700 hover:bg-red-800 text-white rounded-xl text-xs font-black uppercase inline-flex items-center gap-1.5 cursor-pointer"
                                        >
                                            <Printer className="w-4 h-4" />
                                            Imprimir
                                        </button>
                                    </div>

                                    <div className="overflow-auto px-6 py-4">
                                        <p className="text-xs font-bold text-slate-600 mb-2">
                                            {reportRows.length} {reportRows.length === 1 ? "registro" : "registros"}
                                            {reportWarehouse ? ` • ${reportWarehouse}` : ""} • {reportStart} al {reportEnd}
                                        </p>
                                        <table className="w-full min-w-[800px] text-left text-xs border-collapse">
                                            <thead>
                                                <tr className="bg-amber-100/80 border-b border-amber-200 text-amber-950 font-bold uppercase text-[11px]">
                                                    <th className="py-2 px-3">Folio Orden</th>
                                                    <th className="py-2 px-3">Almacén</th>
                                                    <th className="py-2 px-3">Quién Desbloqueó</th>
                                                    <th className="py-2 px-3">Fecha y Hora</th>
                                                    <th className="py-2 px-3 text-center">Veces</th>
                                                    <th className="py-2 px-3">Auxiliar de Muestras</th>
                                                    <th className="py-2 px-3">Motivo / Detalle</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-amber-100 text-slate-700">
                                                {reportRows.length > 0 ? (
                                                    reportRows.map((inc: any) => (
                                                        <tr key={inc.id}>
                                                            <td className="py-2 px-3 font-mono font-bold">{inc.order_folio || "N/A"}</td>
                                                            <td className="py-2 px-3">{inc.warehouse || "N/A"}</td>
                                                            <td className="py-2 px-3 font-bold">{inc.unlocked_by_name || "N/A"}</td>
                                                            <td className="py-2 px-3 font-mono whitespace-nowrap">{inc.unlocked_at_formatted || "N/A"}</td>
                                                            <td className="py-2 px-3 text-center font-bold">{inc.unlock_count || 1}</td>
                                                            <td className="py-2 px-3">{inc.assistant_name || "No asignado"}</td>
                                                            <td className="py-2 px-3">{inc.reason || ""}</td>
                                                        </tr>
                                                    ))
                                                ) : (
                                                    <tr>
                                                        <td colSpan={7} className="py-8 text-center text-slate-400 font-medium">
                                                            {reportLoading ? "Cargando..." : "No hay incidencias con los filtros seleccionados."}
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* Stepper Progress Bar (Hidden for Estibadores y cuando Incidencias está abierto) */}
                {isEstibadorUser || isIncidentsOpen ? null : (
                    <div className="mb-6 bg-white rounded-2xl shadow-sm border border-gray-200/80 p-4">
                        <div className="flex items-center justify-between max-w-2xl mx-auto">
                            {/* Step 1 Indicator */}
                            <button
                                type="button"
                                onClick={() => setCurrentStep(1)}
                                className={`flex items-center gap-3 text-left transition-all ${
                                    currentStep === 1
                                        ? "opacity-100"
                                        : "opacity-75 hover:opacity-100 cursor-pointer"
                                }`}
                            >
                                <div
                                    className={`w-10 h-10 rounded-xl flex items-center justify-center font-bold text-sm transition-all ${
                                        currentStep === 1
                                            ? "bg-indigo-600 text-white shadow-md shadow-indigo-200 ring-4 ring-indigo-50"
                                            : scannedOrder
                                            ? "bg-emerald-600 text-white shadow-sm"
                                            : "bg-gray-100 text-gray-500"
                                    }`}
                                >
                                    {scannedOrder && currentStep === 2 ? (
                                        <Check className="w-5 h-5 stroke-[3]" />
                                    ) : (
                                        "1"
                                    )}
                                </div>
                                <div>
                                    <span className="block text-xs uppercase font-bold text-gray-400">
                                        Paso 1
                                    </span>
                                    <span
                                        className={`text-sm font-bold ${
                                            currentStep === 1 ? "text-indigo-950" : "text-gray-700"
                                        }`}
                                    >
                                        Escanear QR / Folio
                                    </span>
                                </div>
                            </button>

                            {/* Step Divider */}
                            <div className="flex-1 mx-4 sm:mx-8 h-0.5 bg-gray-200 relative">
                                <div
                                    className={`absolute inset-0 bg-indigo-600 transition-all duration-300 ${
                                        currentStep === 2 ? "w-full" : "w-0"
                                    }`}
                                />
                            </div>

                            {/* Step 2 Indicator */}
                            <div
                                className={`flex items-center gap-3 text-left transition-all ${
                                    currentStep === 2 ? "opacity-100" : "opacity-50"
                                }`}
                            >
                                <div
                                    className={`w-10 h-10 rounded-xl flex items-center justify-center font-bold text-sm transition-all ${
                                        currentStep === 2
                                            ? "bg-indigo-600 text-white shadow-md shadow-indigo-200 ring-4 ring-indigo-50"
                                            : "bg-gray-100 text-gray-400"
                                    }`}
                                >
                                    2
                                </div>
                                <div>
                                    <span className="block text-xs uppercase font-bold text-gray-400">
                                        Paso 2
                                    </span>
                                    <span
                                        className={`text-sm font-bold ${
                                            currentStep === 2 ? "text-indigo-950" : "text-gray-500"
                                        }`}
                                    >
                                        Asignación y Carga
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* Form Card & Historial de Notas de Estiba */}
                {((!isIncidentsOpen && !isEstibadorUser) || (isEstibadorUser && estibadoresTab === "nota_estiba")) && (
                    <div className="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-6 md:p-8 mb-8">
                    {/* STEP 1: SCAN QR / ENTER FOLIO */}
                    {currentStep === 1 && (
                        <div className="animate-fade-in">
                            <div className="text-center max-w-xl mx-auto mb-6">
                                <div className="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-indigo-50 text-indigo-600 mb-3 shadow-inner">
                                    <QrCode className="w-8 h-8" />
                                </div>
                                <h3 className="text-xl font-extrabold text-gray-900">
                                    {isEstibadorUser ? "Escanear QR para Editar Nota de Estiba" : "Escanear Código QR de Orden de Embarque"}
                                </h3>
                                <p className="text-sm text-gray-500 mt-1">
                                    {isEstibadorUser
                                        ? "Pase la pistola lectora o use la cámara para escanear el código QR y abrir la Nota de Estiba a Camión (GLS-AP-FO-002)."
                                        : "Utilice el lector óptico, la cámara del dispositivo o escriba el folio para comenzar el proceso de carga."}
                                </p>
                            </div>

                            <div className="max-w-2xl mx-auto">
                                <div className="flex flex-col sm:flex-row gap-3">
                                    <div className="relative flex-1">
                                        <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                            <QrCode className="h-5 w-5 text-indigo-500" />
                                        </div>
                                        <input
                                            ref={qrInputRef}
                                            type="text"
                                            value={searchQr}
                                            onChange={(e) => setSearchQr(e.target.value.toUpperCase())}
                                            onKeyDown={(e) => e.key === "Enter" && handleSearchOrder()}
                                            placeholder="Ej: PA2026-0005 o escanear código..."
                                            className="block w-full pl-12 pr-10 py-3.5 rounded-xl border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 font-bold text-gray-900 uppercase placeholder-gray-400 text-base"
                                        />
                                        {searchQr && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setSearchQr("");
                                                    setScannedOrder(null);
                                                }}
                                                className="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600"
                                            >
                                                <X className="w-5 h-5" />
                                            </button>
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setIsCameraOpen(true)}
                                        className="inline-flex items-center justify-center px-5 py-3.5 border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 rounded-xl shadow-sm text-sm font-bold transition gap-2"
                                        title="Escanear con cámara"
                                    >
                                        <Camera className="w-5 h-5 text-indigo-600" />
                                        <span>Cámara</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => handleSearchOrder()}
                                        disabled={isSearchingQr || !searchQr.trim()}
                                        className="inline-flex items-center justify-center px-7 py-3.5 border border-transparent rounded-xl shadow-md text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none transition disabled:opacity-50 gap-2"
                                    >
                                        <Search className="w-4 h-4" />
                                        {isSearchingQr ? "Buscando..." : "Siguiente"}
                                    </button>
                                </div>

                                <div className="mt-6 flex items-center justify-center gap-2 text-xs text-gray-400">
                                    <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
                                    <span>Lector óptico listo para captura automática al presionar Enter</span>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* STEP 2: ORDER DETAILS & ASSIGNMENT FORM */}
                    {currentStep === 2 && scannedOrder && (
                        <div className="animate-fade-in">
                            {/* Identified Order Header Badge */}
                            <div className="mb-6 p-4 rounded-xl bg-gradient-to-r from-indigo-50 via-slate-50 to-indigo-50 border border-indigo-100 flex flex-wrap items-center justify-between gap-4">
                                <div className="flex items-center gap-3.5">
                                    <div className="w-12 h-12 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-sm font-bold">
                                        <FileText className="w-6 h-6" />
                                    </div>
                                    <div>
                                        <div className="flex items-center gap-2.5">
                                            <span className="text-xl font-extrabold text-indigo-950">
                                                {scannedOrder.folio}
                                            </span>
                                            <span className="text-xs bg-emerald-100 text-emerald-800 font-bold px-2.5 py-0.5 rounded-full flex items-center gap-1">
                                                <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                                                Orden Identificada
                                            </span>
                                        </div>
                                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 mt-1 font-medium">
                                            <span>
                                                <strong className="text-gray-900">Operador:</strong> {scannedOrder.operator_name || "N/A"}
                                            </span>
                                            <span>•</span>
                                            <span>
                                                <strong className="text-gray-900">Placas:</strong> {scannedOrder.tractor_plate || "N/A"}{" "}
                                                {scannedOrder.trailer_plate ? `/ ${scannedOrder.trailer_plate}` : ""}
                                            </span>
                                            <span>•</span>
                                            <span>
                                                <strong className="text-gray-900">Producto:</strong>{" "}
                                                {scannedOrder.product_text ||
                                                    (typeof scannedOrder.product === "object"
                                                        ? scannedOrder.product?.name
                                                        : scannedOrder.product) ||
                                                    scannedOrder.items?.[0]?.product?.name ||
                                                    "N/A"}
                                            </span>
                                            <span>•</span>
                                            <span>
                                                <strong className="text-gray-900">Presentación:</strong>{" "}
                                                <span className={`inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-extrabold ${isEnvasado ? "bg-indigo-50 text-indigo-700 border border-indigo-200" : "bg-amber-50 text-amber-800 border border-amber-200"}`}>
                                                    {scannedOrder.presentation || (isEnvasado ? "ENVASADO" : "GRANEL")}
                                                    {scannedOrder.sacks_count ? ` (${scannedOrder.sacks_count})` : ""}
                                                </span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={handleResetToStep1}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-300 bg-white text-xs font-bold text-gray-700 hover:bg-gray-50 transition shadow-sm"
                                >
                                    <ArrowLeft className="w-3.5 h-3.5" />
                                    Cambiar Orden
                                </button>
                            </div>

                            {/* Main Form Fields */}
                            <form onSubmit={handleSave}>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                    {!isEstibadorUser && (
                                        <>
                                            {/* Lote que cargará */}
                                            <div>
                                                <label className="block text-sm font-semibold text-gray-700 mb-1.5">
                                                    Lote que cargará
                                                </label>
                                                <div className="relative">
                                                    <select
                                                        value={selectedLotId}
                                                        onChange={(e) => {
                                                            const lotId = e.target.value;
                                                            setSelectedLotId(lotId);
                                                            const lot = lots.find((l) => l.id.toString() === lotId);
                                                            if (lot?.warehouse) {
                                                                setWarehouse(lot.warehouse);
                                                            }
                                                        }}
                                                        className="w-full appearance-none rounded-xl border border-gray-300 bg-white px-4 py-3 pr-10 text-gray-800 font-medium shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                                    >
                                                        <option value="">Seleccione un lote...</option>
                                                        {lots
                                                            .filter((lot) => {
                                                                const scannedProd = String(
                                                                    scannedOrder?.product_text ||
                                                                        (typeof scannedOrder?.product === "object"
                                                                            ? scannedOrder?.product?.name
                                                                            : scannedOrder?.product) ||
                                                                        scannedOrder?.items?.[0]?.product?.name ||
                                                                        ""
                                                                ).toUpperCase();
                                                                const isDap = /\bDAP\b/.test(scannedProd);
                                                                const folioNorm = String(lot.folio || "").trim().toUpperCase();
                                                                const isNaLot = folioNorm === "N/A" || folioNorm === "NA";
                                                                if (isDap) {
                                                                    return isNaLot;
                                                                }
                                                                return !isNaLot && normalizeWarehouseNumber(lot.warehouse) === selectedWarehouseId;
                                                            })
                                                            .map((lot) => (
                                                            <option key={lot.id} value={lot.id}>
                                                                {lot.folio} {lot.cubicle ? `(Cubículo ${lot.cubicle})` : ""}
                                                            </option>
                                                        ))}
                                                    </select>
                                                    <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3.5 text-gray-400">
                                                        <ChevronsUpDown className="w-5 h-5" />
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Número de almacén */}
                                            <div>
                                                <label className="block text-sm font-semibold text-gray-700 mb-1.5">
                                                    Número de almacén
                                                </label>
                                                <div className="relative">
                                                    <input
                                                        type="text"
                                                        readOnly
                                                        value={warehouse}
                                                        placeholder={`Almacen ${selectedWarehouseId}`}
                                                        className="w-full rounded-xl border border-gray-300 bg-gray-50 px-4 py-3 text-gray-700 font-medium shadow-sm cursor-not-allowed"
                                                    />
                                                </div>
                                            </div>
                                        </>
                                    )}

                                    {/* Encargado de Cuadrilla y Auxiliar de Carga (Solo para Envasado) */}
                                    {isEnvasado && (
                                        <>
                                            <div>
                                                <label className="block text-sm font-semibold text-gray-700 mb-1.5">
                                                    Encargado de Cuadrilla
                                                </label>
                                                <SquadLeaderDropdown
                                                    value={squadLeader}
                                                    initialSquadLeaders={squad_leaders}
                                                    onChange={(name) => setSquadLeader(name)}
                                                />
                                            </div>

                                            {/* Auxiliar de Carga */}
                                            <div>
                                                <label className="block text-sm font-semibold text-gray-700 mb-1.5">
                                                    Auxiliar de Carga
                                                </label>
                                                <LoadingAssistantDropdown
                                                    value={loadingAssistant}
                                                    initialAssistants={assistants}
                                                    allowedNames={assignedAssistantNamesForWarehouse}
                                                    emptyMessage={`Sin auxiliares asignados a Almacén 0${selectedWarehouseId}`}
                                                    onChange={(name) => setLoadingAssistant(name)}
                                                />

                                                {/* Validación de asignación del auxiliar seleccionado */}
                                                {selectedAssistantAssignment ? (
                                                    <>
                                                        <div className="mt-1.5 flex items-center justify-between text-xs bg-indigo-50 border border-indigo-200 rounded-lg px-2.5 py-1 text-indigo-900 font-bold">
                                                            <span className="flex items-center gap-1.5">
                                                                <UserCheck className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                                                                <span>
                                                                    Auxiliar asignado en {selectedAssistantAssignment.warehouseName}:{" "}
                                                                    <strong className="text-indigo-950">
                                                                        {selectedAssistantAssignment.assistantName}
                                                                    </strong>
                                                                </span>
                                                            </span>
                                                        </div>

                                                        {/* Ensacadoras y tolva asignadas a este auxiliar */}
                                                        <div className="mt-2 p-2 rounded-xl bg-slate-50 border border-indigo-100 flex items-center justify-between flex-wrap gap-2 text-xs">
                                                            <div className="flex items-center gap-2">
                                                                <Settings className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                                                                <span className="font-bold text-gray-700 text-[11px]">Ensacadoras Operativas:</span>
                                                                <span className="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800 font-mono font-bold text-[11px]">
                                                                    Izq: {selectedAssistantAssignment.leftTag}
                                                                </span>
                                                                <span className="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-mono font-bold text-[11px]">
                                                                    Der: {selectedAssistantAssignment.rightTag}
                                                                </span>
                                                            </div>
                                                            <span className="text-[10px] font-bold text-indigo-600">
                                                                Tolva {selectedAssistantAssignment.hopperTag}
                                                            </span>
                                                        </div>
                                                    </>
                                                ) : loadingAssistant ? (
                                                    <>
                                                        <div className="mt-1.5 text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1 flex items-center gap-1.5 font-semibold">
                                                            <Info className="w-3.5 h-3.5 text-amber-600 shrink-0" />
                                                            <span>
                                                                El auxiliar <strong className="font-bold">{loadingAssistant}</strong> no tiene tolva ni ensacadoras asignadas.
                                                            </span>
                                                        </div>

                                                        <div className="mt-2 p-2 rounded-xl bg-gray-50 border border-gray-200 flex items-center justify-between flex-wrap gap-2 text-xs">
                                                            <div className="flex items-center gap-2">
                                                                <Settings className="w-3.5 h-3.5 text-gray-400 shrink-0" />
                                                                <span className="font-bold text-gray-500 text-[11px]">Ensacadoras Operativas:</span>
                                                                <span className="px-2 py-0.5 rounded bg-gray-200 text-gray-600 font-mono font-bold text-[11px]">
                                                                    Sin asignación
                                                                </span>
                                                            </div>
                                                            <span className="text-[10px] font-bold text-gray-400">
                                                                Sin tolva asignada
                                                            </span>
                                                        </div>
                                                    </>
                                                ) : (
                                                    <div className="mt-1.5 text-[11px] text-gray-500 bg-gray-50 border border-gray-200 rounded-lg px-2.5 py-1 flex items-center gap-1.5">
                                                        <Info className="w-3.5 h-3.5 text-gray-400 shrink-0" />
                                                        <span>Seleccione un auxiliar de carga para ver su tolva y ensacadoras asignadas.</span>
                                                    </div>
                                                )}
                                            </div>
                                        </>
                                    )}

                                    {/* Encargado de Almacén / Turno */}
                                    <div>
                                        <label className="block text-sm font-semibold text-gray-700 mb-1.5">
                                            Encargado de Almacén
                                        </label>
                                        <input
                                            type="text"
                                            readOnly
                                            value={currentUserName}
                                            className="w-full rounded-xl border border-gray-300 bg-gray-50 px-4 py-3 text-gray-700 font-medium shadow-sm cursor-not-allowed"
                                        />
                                    </div>

                                    {isEstibadorUser && (
                                        <>
                                            {/* Lista de Verificador */}
                                            <div>
                                                <label className="block text-sm font-semibold text-gray-700 mb-1.5">
                                                    Verificador
                                                </label>
                                                <VerifierDropdown
                                                    value={verifier}
                                                    initialVerifiers={verifiers}
                                                    onChange={(name) => setVerifier(name)}
                                                />
                                            </div>

                                            {/* Cantidad de estibas y número de sacos (+) */}
                                            <div className="md:col-span-2">
                                                <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
                                                    <label className="block text-sm font-semibold text-gray-700">
                                                        Estibas y Número de Sacos
                                                    </label>
                                                    <div className="flex items-center gap-2">
                                                        <span
                                                            className={`text-xs font-bold px-2.5 py-1 rounded-lg border ${
                                                                expectedSacksForOrder > 0 && totalSacksCaptured === expectedSacksForOrder
                                                                    ? "text-emerald-800 bg-emerald-50 border-emerald-200"
                                                                    : "text-indigo-800 bg-indigo-50 border-indigo-200"
                                                            }`}
                                                        >
                                                            {totalEstibasCaptured} / 24 estibas • {totalSacksCaptured}
                                                            {expectedSacksForOrder > 0 ? ` / ${expectedSacksForOrder}` : ""} sacos
                                                        </span>
                                                        <button
                                                            type="button"
                                                            onClick={handleAddStowageGroup}
                                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition"
                                                            title="Agregar cantidad de estibas y número de sacos"
                                                        >
                                                            <Plus className="w-4 h-4" />
                                                            Agregar Estibas / Sacos
                                                        </button>
                                                    </div>
                                                </div>

                                                {stowageGroups.length > 0 ? (
                                                    <div className="space-y-2 bg-slate-50 border border-slate-200 rounded-xl p-3">
                                                        {(() => {
                                                            let cursor = 1;
                                                            return stowageGroups.map((group, idx) => {
                                                                const start = cursor;
                                                                const end = Math.min(24, cursor + group.count - 1);
                                                                cursor = end + 1;
                                                                const rangeText = start === end ? `Estiba ${start}` : `Del ${start} al ${end}`;
                                                                return (
                                                                    <div
                                                                        key={idx}
                                                                        className="flex items-center justify-between gap-3 bg-white border border-indigo-100 rounded-lg px-3.5 py-2 shadow-2xs"
                                                                    >
                                                                        <div className="flex flex-wrap items-center gap-2 text-xs font-bold text-gray-800">
                                                                            <span className="px-2 py-0.5 rounded bg-indigo-100 text-indigo-900 font-mono">
                                                                                {rangeText} ({group.count} {group.count === 1 ? "estiba" : "estibas"})
                                                                            </span>
                                                                            <span className="text-emerald-700 font-extrabold">
                                                                                {group.sacks} sacos c/u
                                                                            </span>
                                                                            <span className="text-gray-400 font-medium">
                                                                                (Subtotal: {group.count * group.sacks} sacos)
                                                                            </span>
                                                                        </div>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                setStowageGroups((prev) => prev.filter((_, i) => i !== idx))
                                                                            }
                                                                            className="p-1.5 rounded-lg text-red-500 hover:bg-red-50 transition"
                                                                            title="Eliminar grupo"
                                                                        >
                                                                            <Trash2 className="w-4 h-4" />
                                                                        </button>
                                                                    </div>
                                                                );
                                                            });
                                                        })()}
                                                    </div>
                                                ) : (
                                                    <div className="border border-dashed border-gray-300 rounded-xl p-4 text-center text-xs text-gray-500 bg-gray-50/60">
                                                        Presione el ícono <b className="text-indigo-700">(+)</b> para capturar la cantidad de estibas y el número de sacos (ej. 9 estibas de 120 sacos, 1 de 180 sacos).
                                                    </div>
                                                )}
                                            </div>

                                            {/* Observaciones -> Comentarios Nota de Estiba */}
                                            <div className="md:col-span-2">
                                                <label className="block text-sm font-semibold text-gray-700 mb-1.5">
                                                    Observaciones
                                                </label>
                                                <textarea
                                                    rows={2}
                                                    value={estibaObservations}
                                                    onChange={(e) => setEstibaObservations(e.target.value)}
                                                    placeholder="Comentarios para la Nota de Estiba..."
                                                    className="w-full rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-gray-800 font-medium shadow-sm focus:border-indigo-500 focus:ring-indigo-500 uppercase text-sm"
                                                />
                                            </div>
                                        </>
                                    )}
                                </div>

                                {/* Submit & Back Buttons */}
                                <div className="flex items-center gap-3">
                                    <button
                                        type="button"
                                        onClick={handleResetToStep1}
                                        className="inline-flex items-center justify-center px-6 py-3 rounded-xl border border-gray-300 shadow-sm text-sm font-bold text-gray-700 bg-white hover:bg-gray-50 focus:outline-none transition"
                                    >
                                        Atrás
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={isSaving}
                                        className="inline-flex items-center justify-center px-8 py-3 rounded-xl shadow-md text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none transition-all duration-200 transform hover:-translate-y-0.5 disabled:opacity-50"
                                    >
                                        {isSaving
                                            ? "Guardando..."
                                            : isEstibadorUser
                                            ? "Guardar y Ver Nota de Estiba"
                                            : isEnvasado
                                            ? "Guardar y Realizar Muestreo"
                                            : "Guardar Embarque"}
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}
                </div>
                )}

                {/* Table Section: HISTORIAL (Solo en proceso regular o dentro de la tarjeta Nota de Estiba) */}
                {(!isIncidentsOpen && (!isEstibadorUser || estibadoresTab === "nota_estiba")) && (
                    <div className="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden w-full">
                        <div className="p-5 md:p-6 bg-white border-b border-gray-100 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                            <div>
                                <div className="flex items-center gap-2.5 flex-wrap">
                                    <h3 className="text-xl font-extrabold text-indigo-950 uppercase tracking-wide">
                                        {isEstibadorUser ? "Historial de Notas de Estiba" : "Historial de Órdenes de Embarque"}
                                    </h3>
                                    <button
                                        type="button"
                                        onClick={() => setIsWarehouseModalOpen(true)}
                                        className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 shadow-sm transition-colors cursor-pointer"
                                        title="Cambiar filtro de almacén"
                                    >
                                        <Warehouse className="w-3.5 h-3.5 text-indigo-600" />
                                        <span>ALMACÉN 0{selectedWarehouseId}</span>
                                        {selectedWarehouseId === 5 && (
                                            <span className="text-indigo-900 font-black">
                                                {selectedCubicle ? `(Cubículo 0${selectedCubicle})` : "(Todos los cubículos)"}
                                            </span>
                                        )}
                                        <Settings className="w-3 h-3 ml-0.5 text-indigo-400" />
                                    </button>
                                </div>
                                <p className="text-xs text-gray-500 mt-0.5">
                                    {isEstibadorUser
                                        ? "Registro de notas de estiba a camión (GLS-AP-FO-002) generadas para este almacén."
                                        : "Consulta de órdenes en proceso de carga y finalizadas asignadas a este almacén."}
                                </p>
                            </div>
                            <div className="relative w-full sm:w-72">
                                <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <Search className="h-4 w-4 text-gray-400" />
                                </div>
                                <input
                                    type="text"
                                    value={historySearch}
                                    onChange={(e) => setHistorySearch(e.target.value)}
                                    placeholder={isEstibadorUser ? "Filtrar folio, operador, placas..." : "Filtrar folio, operador..."}
                                    className="block w-full pl-9 pr-3 py-1.5 text-xs rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </div>
                        </div>

                        <div className="w-full overflow-x-auto">
                            <table className="w-full min-w-[1150px] table-auto divide-y divide-gray-200 text-xs">
                            <thead className="bg-[#1e1b4b] text-white">
                                <tr>
                                    <th className="w-10 px-2 py-3.5 text-center font-bold uppercase tracking-wider">
                                        <Settings className="w-3.5 h-3.5 mx-auto text-indigo-300 opacity-60" />
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        FOLIO
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        LOTE
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        OPERADOR
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        LÍDER CUADRILLA
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        PRODUCTO
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        PLACAS
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        HORA INI.
                                    </th>
                                    <th className="px-2.5 py-3.5 text-left font-bold uppercase tracking-wider whitespace-nowrap">
                                        HORA FIN.
                                    </th>
                                    <th className="px-2.5 py-3.5 text-center font-bold uppercase tracking-wider whitespace-nowrap">
                                        CRONÓMETRO
                                    </th>
                                    <th className="px-2.5 py-3.5 text-center font-bold uppercase tracking-wider whitespace-nowrap">
                                        {isEstibadorUser ? "ACCIONES" : "ACCIÓN"}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="bg-white divide-y divide-gray-100">
                                {paginatedHistory.length > 0 ? (
                                    paginatedHistory.map((row) => {
                                        const samplingStatus = getOrderSamplingStatus(row);
                                        return (
                                        <tr
                                            key={row.id}
                                            className="hover:bg-indigo-50/50 transition-colors duration-150"
                                        >
                                            {/* Gear Menu */}
                                            <td className="px-2 py-2.5 text-center whitespace-nowrap">
                                                <Menu as="div" className="relative inline-block text-left">
                                                    <Menu.Button className="p-1 rounded-md text-gray-400 hover:text-indigo-600 hover:bg-indigo-50">
                                                        <MoreHorizontal className="w-4 h-4" />
                                                    </Menu.Button>
                                                    <Transition
                                                        as={Fragment}
                                                        enter="transition ease-out duration-100"
                                                        enterFrom="transform opacity-0 scale-95"
                                                        enterTo="transform opacity-100 scale-100"
                                                        leave="transition ease-in duration-75"
                                                        leaveFrom="transform opacity-100 scale-100"
                                                        leaveTo="transform opacity-0 scale-95"
                                                    >
                                                        <Menu.Items className="absolute left-0 z-50 mt-1 w-48 origin-top-left rounded-xl bg-white p-1 shadow-lg ring-1 ring-black/5 focus:outline-none text-xs">
                                                            {!isEstibadorUser && (
                                                                <Menu.Item>
                                                                    {({ active }) => (
                                                                        <a
                                                                            href={route("documentation.print-order", row.id)}
                                                                            target="_blank"
                                                                            rel="noopener noreferrer"
                                                                            className={`flex items-center gap-2 px-3 py-2 rounded-lg font-bold ${
                                                                                active ? "bg-indigo-600 text-white" : "text-gray-700"
                                                                            }`}
                                                                        >
                                                                            <Printer className="w-3.5 h-3.5" />
                                                                            Imprimir OE
                                                                        </a>
                                                                    )}
                                                                </Menu.Item>
                                                            )}
                                                            {(() => {
                                                                const rowIsEnvasado = isRowEnvasado(row);

                                                                if (!rowIsEnvasado) return null;

                                                                return (
                                                                    <>
                                                                        {(!isEstibadorUser || !isStowagePlanCompleted(row)) && (
                                                                            <Menu.Item>
                                                                                {({ active }) => (
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() => handleOpenStowagePlan(row)}
                                                                                        className={`flex w-full items-center gap-2 px-3 py-2 rounded-lg font-bold text-left ${
                                                                                            active ? "bg-indigo-600 text-white" : "text-gray-700"
                                                                                        }`}
                                                                                    >
                                                                                        <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-600" />
                                                                                        Nota de Estiba (GLS-AP-FO-002)
                                                                                    </button>
                                                                                )}
                                                                            </Menu.Item>
                                                                        )}
                                                                        {isEstibadorUser && isStowagePlanCompleted(row) && (
                                                                            <Menu.Item>
                                                                                {({ active }) => (
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() => handleDelete(row.id, row.folio)}
                                                                                        className={`flex w-full items-center gap-2 px-3 py-2 rounded-lg font-bold text-left text-red-600 ${
                                                                                            active ? "bg-red-50 text-red-700" : ""
                                                                                        }`}
                                                                                    >
                                                                                        <Trash2 className="w-3.5 h-3.5 text-red-600" />
                                                                                        Eliminar Nota de Estiba
                                                                                    </button>
                                                                                )}
                                                                            </Menu.Item>
                                                                        )}
                                                                    </>
                                                                );
                                                            })()}
                                                        </Menu.Items>
                                                    </Transition>
                                                </Menu>
                                            </td>

                                            {/* Folio & Warehouse */}
                                            <td className="px-2.5 py-2.5 font-bold text-indigo-700 uppercase whitespace-nowrap text-left">
                                                {isEstibadorUser ? (
                                                    <span className="block font-extrabold text-[11px] text-gray-900">
                                                        {row.folio}
                                                    </span>
                                                ) : (
                                                    <a
                                                        href={route("documentation.print-order", row.id)}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="hover:underline block font-extrabold text-[11px]"
                                                        title="Ver / Imprimir orden"
                                                    >
                                                        {row.folio}
                                                    </a>
                                                )}
                                                <div className="text-[9px] text-gray-500 font-medium whitespace-nowrap">
                                                    {isVoBoApproved(row) && row.warehouse ? (
                                                        (() => {
                                                            const firstWh = row.first_warehouse || row.stowage_plan?.first_warehouse;
                                                            const secondWh = row.second_warehouse || row.stowage_plan?.second_warehouse;
                                                            const thirdWh = row.third_warehouse || row.stowage_plan?.third_warehouse;
                                                            const currentWh = row.warehouse;
                                                            const whList: Array<{ label: string; wh: string }> = [];
                                                            if (firstWh) whList.push({ label: "1°", wh: firstWh });
                                                            if (secondWh && (!firstWh || normalizeWarehouseNumber(secondWh) !== normalizeWarehouseNumber(firstWh))) {
                                                                whList.push({ label: "2°", wh: secondWh });
                                                            }
                                                            const finalWh = thirdWh || currentWh;
                                                            if (finalWh) {
                                                                const lastEntry = whList[whList.length - 1];
                                                                if (!lastEntry || normalizeWarehouseNumber(finalWh) !== normalizeWarehouseNumber(lastEntry.wh)) {
                                                                    whList.push({ label: `${whList.length + 1}°`, wh: finalWh });
                                                                }
                                                            }
                                                            return whList.length > 1 ? (
                                                                <span className="inline-flex items-center gap-1 font-bold text-indigo-700">
                                                                    {whList.map((item, idx) => (
                                                                        <Fragment key={idx}>
                                                                            {idx > 0 && <span className="text-gray-400">→</span>}
                                                                            <span>{item.label} {item.wh}</span>
                                                                        </Fragment>
                                                                    ))}
                                                                    {row.cubicle ? ` • Cub. 0${row.cubicle}` : ""}
                                                                </span>
                                                            ) : (
                                                                <>
                                                                    {currentWh}
                                                                    {row.cubicle ? ` • Cub. 0${row.cubicle}` : ""}
                                                                </>
                                                            );
                                                        })()
                                                    ) : (
                                                        <span className="text-gray-400 italic">Sin Almacén</span>
                                                    )}
                                                </div>
                                                {row.stowage_plan?.weight_adjustment_status === "pending" && (
                                                    <div className="mt-1">
                                                        {isEstibadorUser ? (
                                                            <span
                                                                className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-black bg-amber-100 text-amber-800 border border-amber-300"
                                                                title="Pendiente de ajuste de peso por Control de Almacén, Supervisión PROAGRO o Auxiliar de Supervisión"
                                                            >
                                                                <AlertTriangle className="w-2.5 h-2.5 text-amber-600" />
                                                                Ajuste de Peso Requerido
                                                            </span>
                                                        ) : (
                                                            <button
                                                                type="button"
                                                                onClick={() => handleDirectReturnToScale(row)}
                                                                className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-black bg-amber-100 hover:bg-amber-200 text-amber-800 border border-amber-300 animate-pulse cursor-pointer shadow-xs transition"
                                                                title={row.stowage_plan?.weight_adjustment_notes || 'Unidad regresada de báscula para ajuste de peso. Haga clic para enviar a báscula'}
                                                            >
                                                                <AlertTriangle className="w-2.5 h-2.5 text-amber-600" />
                                                                Ajuste de Peso Requerido
                                                            </button>
                                                        )}
                                                    </div>
                                                )}
                                                {row.stowage_plan?.weight_adjustment_status === "adjusted" && (
                                                    <div className="mt-1">
                                                        <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300" title={row.stowage_plan?.weight_adjustment_resolution_notes || 'Ajuste completado, enviada a verificar peso a báscula'}>
                                                            <CheckCircle2 className="w-2.5 h-2.5 text-emerald-600" />
                                                            Verificando Peso en Báscula
                                                        </span>
                                                    </div>
                                                )}
                                                {isSecondLotActive(row) && (
                                                    <div className="mt-1">
                                                        <span
                                                            className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-black bg-indigo-100 text-indigo-900 border border-indigo-300"
                                                            title={`1er Ticket (${row.first_ticket_number || "1er Lote"}): ${row.first_ticket_net_tons ?? 0} TM${row.second_ticket_net_tons ? ` • 2do Ticket (${row.second_ticket_number || "2do Lote"}): ${row.second_ticket_net_tons} TM` : ""} • Restan: ${row.remaining_programmed_tons ?? 0} TM`}
                                                        >
                                                            <Layers className="w-2.5 h-2.5 text-indigo-700" />
                                                            {(row.second_lot_status || row.stowage_plan?.second_lot_status) === "pending_tare"
                                                                ? `Esp. ${getSplitLotRound(row) >= 3 ? "3ra Tara" : "2da Tara"} (Restan ${row.remaining_programmed_tons ?? 0} TM)`
                                                                : `${getSplitLotLabel(row)} • Restan ${row.remaining_programmed_tons ?? 0} TM`}
                                                        </span>
                                                    </div>
                                                )}
                                            </td>

                                            {/* Lote */}
                                            <td className="px-2.5 py-2.5 text-left whitespace-nowrap" title={row.lot_folio || "Sin Lote"}>
                                                {row.lot_folio ? (
                                                    (() => {
                                                        const firstLot = row.first_lot_folio || row.stowage_plan?.first_lot_folio;
                                                        const secondLot = row.second_lot_folio || row.stowage_plan?.second_lot_folio;
                                                        const thirdLot = row.third_lot_folio || row.stowage_plan?.third_lot_folio;
                                                        const currentLot = row.lot_folio;

                                                        const lotEntries: Array<{ num: number; folio: string }> = [];
                                                        const pushUnique = (folio?: string | null) => {
                                                            const clean = String(folio || "").trim();
                                                            if (!clean) return;
                                                            if (!lotEntries.some((e) => e.folio.toUpperCase() === clean.toUpperCase())) {
                                                                lotEntries.push({ num: lotEntries.length + 1, folio: clean });
                                                            }
                                                        };
                                                        pushUnique(firstLot);
                                                        pushUnique(secondLot);
                                                        pushUnique(thirdLot);
                                                        pushUnique(currentLot);

                                                        return lotEntries.length > 1 ? (
                                                            <div className="flex flex-col gap-1 items-start">
                                                                {lotEntries.map((entry, idx) => {
                                                                    const isLatest = idx === lotEntries.length - 1;
                                                                    return (
                                                                        <span
                                                                            key={entry.num}
                                                                            className={`inline-block px-1.5 py-0.5 rounded-md font-black border ${
                                                                                isLatest
                                                                                    ? "text-[10px] bg-indigo-50 text-indigo-900 border-indigo-200"
                                                                                    : "text-[9.5px] bg-slate-100 text-slate-700 border-slate-300"
                                                                            }`}
                                                                            title={`Lote #${entry.num}: ${entry.folio}`}
                                                                        >
                                                                            {entry.num}° {entry.folio}
                                                                        </span>
                                                                    );
                                                                })}
                                                            </div>
                                                        ) : (
                                                            <span className="inline-block px-1.5 py-0.5 rounded-md text-[10px] font-black bg-indigo-50 text-indigo-900 border border-indigo-200">
                                                                {currentLot}
                                                            </span>
                                                        );
                                                    })()
                                                ) : (
                                                    <span className="text-gray-400 font-medium italic text-xs">
                                                        Sin Lote
                                                    </span>
                                                )}
                                            </td>

                                            {/* Operador */}
                                            <td className="px-2.5 py-2.5 font-semibold text-gray-800 uppercase text-left text-[11px] min-w-[130px]" title={row.operator}>
                                                {row.operator}
                                            </td>

                                            {/* Líder de Cuadrilla */}
                                            <td className="px-2.5 py-2.5 text-gray-700 uppercase text-left text-[11px] min-w-[120px]" title={row.squad_leader}>
                                                {row.squad_leader}
                                            </td>

                                            {/* Producto */}
                                            <td className="px-2.5 py-2.5 text-left text-[11px] min-w-[120px]" title={row.product}>
                                                <div className="font-semibold text-gray-700 uppercase">
                                                    {row.product}
                                                </div>
                                                {row.stowage_count ? (
                                                    <div className="text-[10px] text-indigo-600 font-bold">
                                                        {row.stowage_count} estibas
                                                    </div>
                                                ) : null}
                                            </td>

                                            {/* Placas */}
                                            <td className="px-2.5 py-2.5 font-mono text-gray-600 uppercase text-[10px] whitespace-nowrap text-left" title={row.plates}>
                                                {row.plates}
                                            </td>

                                            {/* Hora Inicial */}
                                            <td className="px-2.5 py-2.5 text-gray-700 text-[10px] leading-tight whitespace-nowrap text-left" title={formatDateTime(row.started_at)}>
                                                {formatDateTime(row.started_at)}
                                            </td>

                                            {/* Hora Final */}
                                            <td className="px-2.5 py-2.5 text-[10px] leading-tight whitespace-nowrap text-left" title={row.finished_at ? formatDateTime(row.finished_at) : "Pendiente"}>
                                                {row.finished_at ? (
                                                    <span className="text-gray-700 font-medium">
                                                        {formatDateTime(row.finished_at)}
                                                    </span>
                                                ) : (
                                                    <span className="text-gray-400 italic font-semibold">
                                                        Pendiente
                                                    </span>
                                                )}
                                            </td>

                                            {/* Cronómetro */}
                                            <td className="px-2.5 py-2.5 text-center text-[11px] whitespace-nowrap">
                                                <LiveStopwatch
                                                    startedAt={row.started_at}
                                                    finishedAt={row.finished_at}
                                                    status={row.status}
                                                />
                                            </td>

                                            {/* Acciones */}
                                            <td className="px-2.5 py-2.5 text-center whitespace-nowrap">
                                                {row.transpaleo_from_order_id && (
                                                    <div className="mb-1 flex justify-center">
                                                        <span
                                                            className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
                                                            title={`Muestras heredadas por Traspaleo desde OE ${row.transpaleo_from_folio || ''}`}
                                                        >
                                                            Muestras por Traspaleo ({row.transpaleo_from_folio || 'OE origen'})
                                                        </span>
                                                    </div>
                                                )}
                                                {isEstibadorUser ? (
                                                    <div className="flex items-center justify-center gap-1 flex-nowrap">
                                                        {isSamplingReleased(row) ? (
                                                            <>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleOpenSampling(row)}
                                                                    className="bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 shrink-0 cursor-pointer"
                                                                    title="Muestreo completado y liberado por Supervisión PROAGRO"
                                                                >
                                                                    <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                                                                    <span>{samplingStatus.samplesCount}/{samplingStatus.targetSamples} • Liberada ✓</span>
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleOpenPrintModal(row.id)}
                                                                    className="bg-emerald-700 hover:bg-emerald-800 text-white font-bold p-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center justify-center shrink-0 cursor-pointer"
                                                                    title="Imprimir Documentos (GLS-AP-FO-002 / 003)"
                                                                >
                                                                    <Printer className="w-3.5 h-3.5" />
                                                                </button>
                                                            </>
                                                        ) : samplingStatus.isCompleted ? (
                                                            <>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleOpenSampling(row)}
                                                                    className="bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 shrink-0 cursor-pointer"
                                                                    title={`Muestras (${samplingStatus.samplesCount}/${samplingStatus.targetSamples}). Haga clic para ver o editar muestras.`}
                                                                >
                                                                    <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                                                                    <span>
                                                                        {isSecondLotActive(row)
                                                                            ? `Editar Muestras (${samplingStatus.samplesCount}/${samplingStatus.targetSamples})`
                                                                            : `${samplingStatus.samplesCount}/${samplingStatus.targetSamples}`}
                                                                    </span>
                                                                </button>
                                                                <span
                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200 shrink-0"
                                                                    title="En espera de que Supervisión PROAGRO libere la toma de muestras"
                                                                >
                                                                    <Clock className="w-3 h-3 text-amber-600" />
                                                                    Pend. Liberación
                                                                </span>
                                                            </>
                                                        ) : row.is_sampling_blocked ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => handleOpenSampling(row)}
                                                                className="bg-rose-600 hover:bg-rose-700 text-white font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 animate-pulse shrink-0 cursor-pointer"
                                                                title="Muestreo bloqueado por peso fuera de límite. Haga clic para que el Supervisor PROAGRO autorice el desbloqueo."
                                                            >
                                                                <Lock className="w-3 h-3" />
                                                                <span>Bloqueado ({samplingStatus.samplesCount}/{samplingStatus.targetSamples})</span>
                                                            </button>
                                                        ) : isVoBoApproved(row) ? (
                                                            row.is_sampling_blocked ? (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleOpenSampling(row)}
                                                                    className="bg-rose-600 hover:bg-rose-700 text-white font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 animate-pulse shrink-0 cursor-pointer"
                                                                    title="Muestreo bloqueado por peso fuera de límite. Haga clic para que el Supervisor PROAGRO autorice el desbloqueo."
                                                                >
                                                                    <Lock className="w-3 h-3" />
                                                                    <span>Bloqueado ({samplingStatus.samplesCount}/{samplingStatus.targetSamples})</span>
                                                                </button>
                                                            ) : (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleOpenSampling(row)}
                                                                        className="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-2.5 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 shrink-0 cursor-pointer"
                                                                        title={`Capturar muestras de pesos de sacos (${samplingStatus.samplesCount}/${samplingStatus.targetSamples})`}
                                                                    >
                                                                        <Scale className="w-3 h-3" />
                                                                        <span>Tomar Muestras ({samplingStatus.samplesCount}/{samplingStatus.targetSamples})</span>
                                                                    </button>
                                                                    {samplingStatus.samplesCount === 0 && (
                                                                        <>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => handleOpenStowagePlan(row)}
                                                                                className="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition shrink-0 cursor-pointer"
                                                                                title="Editar Nota de Estiba (GLS-AP-FO-002)"
                                                                            >
                                                                                <Pencil className="w-3 h-3" />
                                                                                Editar
                                                                            </button>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => handleDelete(row.id, row.folio)}
                                                                                className="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-red-600 hover:bg-red-700 text-white shadow-xs transition shrink-0 cursor-pointer"
                                                                                title="Eliminar Nota de Estiba"
                                                                            >
                                                                                <Trash2 className="w-3 h-3" />
                                                                                Eliminar
                                                                            </button>
                                                                        </>
                                                                    )}
                                                                </>
                                                            )
                                                        ) : (
                                                            <>
                                                                <span
                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200 shrink-0"
                                                                    title="Pendiente de Revisión y VoBo por parte de Supervisión PROAGRO (Paso 2)"
                                                                >
                                                                    <Clock className="w-3 h-3 text-amber-600" />
                                                                    Pendiente VoBo
                                                                </span>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleOpenStowagePlan(row)}
                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition shrink-0 cursor-pointer"
                                                                    title="Editar Nota de Estiba (GLS-AP-FO-002)"
                                                                >
                                                                    <Pencil className="w-3 h-3" />
                                                                    Editar
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleDelete(row.id, row.folio)}
                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-red-600 hover:bg-red-700 text-white shadow-xs transition shrink-0 cursor-pointer"
                                                                    title="Eliminar Nota de Estiba"
                                                                >
                                                                    <Trash2 className="w-3 h-3" />
                                                                    Eliminar
                                                                </button>
                                                            </>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <div className="flex items-center justify-center gap-1 flex-nowrap">
                                                        {samplingStatus.isEnvasado ? (
                                                            <>
                                                                {!isVoBoApproved(row) && (
                                                                    <>
                                                                        {!isControlAlmacenRole && !isAdmin && (
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => handleOpenStowagePlan(row)}
                                                                                className="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold px-1.5 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 shrink-0 cursor-pointer"
                                                                                title="Revisar Nota de Estiba (GLS-AP-FO-002)"
                                                                            >
                                                                                <FileSpreadsheet className="w-3 h-3 text-emerald-700" />
                                                                                <span>Nota Estiba</span>
                                                                            </button>
                                                                        )}

                                                                        <button
                                                                            type="button"
                                                                            onClick={() => handleApproveVoBo(row)}
                                                                            className="bg-green-600 hover:bg-green-700 text-white font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 shrink-0 cursor-pointer"
                                                                            title="Paso 2: Dar visto bueno (VoBo) a la Nota de Estiba para habilitar la toma de muestras"
                                                                        >
                                                                            <CheckCircle2 className="w-3 h-3" />
                                                                            <span>VoBo</span>
                                                                        </button>
                                                                    </>
                                                                )}

                                                                {isVoBoApproved(row) && (
                                                                    <>
                                                                        {isSecondLotPendingAssignment(row) && (
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => handleApproveVoBo(row)}
                                                                                className="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 shrink-0 cursor-pointer"
                                                                                title={`Cambiar Lote y/o Almacén para el ${getSplitLotLabel(row)} (Mantiene intacta la Nota de Estiba)`}
                                                                            >
                                                                                <Warehouse className="w-3 h-3" />
                                                                                <span>{getSplitLotLabel(row)} / Almacén</span>
                                                                            </button>
                                                                        )}
                                                                        {row.is_sampling_blocked ? (
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => handleRemoteUnlock(row)}
                                                                                className="bg-rose-600 hover:bg-rose-700 text-white font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 animate-pulse shrink-0 cursor-pointer"
                                                                                title="Muestreo bloqueado por peso fuera de tolerancia: Haga clic para autorizar el desbloqueo"
                                                                            >
                                                                                <Unlock className="w-3 h-3" />
                                                                                <span>Desbloquear</span>
                                                                            </button>
                                                                        ) : !isSamplingReleased(row) && samplingStatus.isCompleted ? (
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => handleOpenSampling(row)}
                                                                                className="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center gap-1 animate-pulse shrink-0 cursor-pointer"
                                                                                title="Paso 3: Ver / editar toma de muestras y liberar al finalizar"
                                                                            >
                                                                                <Unlock className="w-3 h-3" />
                                                                                <span>Liberar Muestras</span>
                                                                            </button>
                                                                        ) : null}
                                                                    </>
                                                                )}

                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleOpenPrintModal(row.id)}
                                                                    className="bg-emerald-700 hover:bg-emerald-800 text-white font-bold p-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center justify-center shrink-0"
                                                                    title="Imprimir Documentos (GLS-AP-FO-002 / 003)"
                                                                >
                                                                    <Printer className="w-3.5 h-3.5" />
                                                                </button>

                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleDelete(row.id, row.folio)}
                                                                    className="bg-red-800 hover:bg-red-900 text-white font-bold p-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center justify-center shrink-0"
                                                                    title="Eliminar orden del historial"
                                                                >
                                                                    <Trash2 className="w-3.5 h-3.5" />
                                                                </button>
                                                            </>
                                                        ) : (
                                                            <>
                                                                {isSecondLotPendingAssignment(row) && !row.finished_at && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleApproveVoBo(row)}
                                                                        className="bg-amber-600 hover:bg-amber-700 text-white font-bold px-2 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap shrink-0 flex items-center gap-1 cursor-pointer"
                                                                        title={`Seleccionar el ${getSplitLotLabel(row)} y/o Almacén para completar las toneladas programadas`}
                                                                    >
                                                                        <Warehouse className="w-3 h-3" />
                                                                        <span>{getSplitLotLabel(row)} / Almacén</span>
                                                                    </button>
                                                                )}
                                                                {row.status === "loading" && !row.finished_at && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleFinish(row.id, row.folio)}
                                                                        className={`font-bold px-1.5 py-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap shrink-0 flex items-center gap-1 ${
                                                                            row.stowage_plan?.weight_adjustment_status === "pending"
                                                                                ? "bg-amber-600 hover:bg-amber-700 text-white"
                                                                                : "bg-indigo-700 hover:bg-indigo-800 text-white"
                                                                        }`}
                                                                        title={row.stowage_plan?.weight_adjustment_status === "pending" ? "Finalizar ajuste y regresar a báscula para verificar peso" : "Finalizar orden"}
                                                                    >
                                                                        {row.stowage_plan?.weight_adjustment_status === "pending" ? (
                                                                            <>
                                                                                <Scale className="w-3 h-3" />
                                                                                Enviar a Báscula
                                                                            </>
                                                                        ) : (
                                                                            "Finalizar"
                                                                        )}
                                                                    </button>
                                                                )}

                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleDelete(row.id, row.folio)}
                                                                    className="bg-red-800 hover:bg-red-900 text-white font-bold p-1 rounded-md text-[10px] transition shadow-xs whitespace-nowrap flex items-center justify-center shrink-0"
                                                                    title="Eliminar orden del historial"
                                                                >
                                                                    <Trash2 className="w-3.5 h-3.5" />
                                                                </button>
                                                            </>
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                    })
                                ) : (
                                    <tr>
                                        <td colSpan={11} className="px-6 py-12 text-center text-gray-400">
                                            <Package className="mx-auto h-10 w-10 mb-2 opacity-40" />
                                            <p className="text-sm font-medium">
                                                {isEstibadorUser
                                                    ? `No hay notas de estiba generadas para Almacén 0${selectedWarehouseId}`
                                                    : `No hay registros en el historial de carga para Almacén 0${selectedWarehouseId}`}
                                                {selectedWarehouseId === 5 && selectedCubicle ? ` (Cubículo 0${selectedCubicle})` : ""}
                                            </p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    {filteredHistory.length > historyPageSize && (
                        <div className="px-6 py-3 bg-gray-50 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <p className="text-xs text-gray-500 font-medium">
                                Mostrando <span className="font-bold">{(safeHistoryPage - 1) * historyPageSize + 1}</span> a{" "}
                                <span className="font-bold">{Math.min(safeHistoryPage * historyPageSize, filteredHistory.length)}</span> de{" "}
                                <span className="font-bold">{filteredHistory.length}</span> registros
                            </p>
                            <div className="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    disabled={safeHistoryPage === 1}
                                    onClick={() => setHistoryPage((prev) => Math.max(1, prev - 1))}
                                    className="px-2.5 py-1 rounded border border-gray-300 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                                >
                                    Anterior
                                </button>
                                {visibleHistoryPages.map((page, idx) =>
                                    page === "..." ? (
                                        <span key={`hist-ellipsis-${idx}`} className="px-1.5 text-xs text-gray-400">
                                            ...
                                        </span>
                                    ) : (
                                        <button
                                            type="button"
                                            key={page}
                                            onClick={() => setHistoryPage(page)}
                                            className={`px-2.5 py-1 rounded border text-xs font-medium transition-colors ${
                                                safeHistoryPage === page
                                                    ? "bg-indigo-700 text-white border-indigo-700"
                                                    : "border-gray-300 bg-white text-gray-600 hover:bg-gray-50"
                                            }`}
                                        >
                                            {page}
                                        </button>
                                    )
                                )}
                                <button
                                    type="button"
                                    disabled={safeHistoryPage === historyTotalPages}
                                    onClick={() => setHistoryPage((prev) => Math.min(historyTotalPages, prev + 1))}
                                    className="px-2.5 py-1 rounded border border-gray-300 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                                >
                                    Siguiente
                                </button>
                            </div>
                        </div>
                    )}
                </div>
                )}
            </div>

            {/* Warehouse Selection Modal (like Báscula Modal) */}
            <WarehouseModal
                isOpen={isWarehouseModalOpen}
                onClose={() => setIsWarehouseModalOpen(false)}
                currentWarehouse={selectedWarehouseId}
                currentCubicle={selectedCubicle}
                onSelect={handleSelectWarehouse}
            />

            {/* Qr Scanner Modal for Camera Scanning */}
            <QrScannerModal
                isOpen={isCameraOpen}
                onClose={() => setIsCameraOpen(false)}
                onScan={(code) => {
                    if (code) {
                        setIsCameraOpen(false);
                        setSearchQr(code);
                        handleSearchOrder(code);
                    }
                }}
                title="Escanear Código QR de OE"
            />

            {/* Modal "Embarque guardado" (Pixel-perfect matching Image 3) */}
            <Transition.Root show={showSuccessModal} as={Fragment}>
                <Dialog
                    as="div"
                    className="relative z-50"
                    onClose={() => setShowSuccessModal(false)}
                >
                    <Transition.Child
                        as={Fragment}
                        enter="ease-out duration-300"
                        enterFrom="opacity-0"
                        enterTo="opacity-100"
                        leave="ease-in duration-200"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <div className="fixed inset-0 bg-black/40 backdrop-blur-sm transition-opacity" />
                    </Transition.Child>

                    <div className="fixed inset-0 z-10 overflow-y-auto">
                        <div className="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                            <Transition.Child
                                as={Fragment}
                                enter="ease-out duration-300"
                                enterFrom="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                                enterTo="opacity-100 translate-y-0 sm:scale-100"
                                leave="ease-in duration-200"
                                leaveFrom="opacity-100 translate-y-0 sm:scale-100"
                                leaveTo="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                            >
                                <Dialog.Panel className="relative transform overflow-hidden rounded-3xl bg-white px-8 pb-8 pt-10 text-center shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-md">
                                    {/* Circular Checkmark Badge */}
                                    <div className="mx-auto flex h-24 w-24 items-center justify-center rounded-full border-4 border-green-200 bg-green-50/50">
                                        <Check className="h-12 w-12 text-green-500 stroke-[3]" />
                                    </div>

                                    {/* Modal Text */}
                                    <div className="mt-6">
                                        <Dialog.Title
                                            as="h3"
                                            className="text-2xl font-bold leading-6 text-gray-800"
                                        >
                                            Embarque guardado
                                        </Dialog.Title>
                                        <div className="mt-3">
                                            <p className="text-sm text-gray-500">
                                                El embarque se guardó correctamente.
                                            </p>
                                        </div>
                                    </div>

                                    {/* Action Button */}
                                    <div className="mt-8">
                                        <button
                                            type="button"
                                            className="inline-flex justify-center rounded-xl bg-indigo-600 px-8 py-2.5 text-sm font-bold text-white shadow-md hover:bg-indigo-700 focus:outline-none transition duration-150"
                                            onClick={() => setShowSuccessModal(false)}
                                        >
                                            Entendido
                                        </button>
                                    </div>
                                </Dialog.Panel>
                            </Transition.Child>
                        </div>
                    </div>
                </Dialog>
            </Transition.Root>
            {/* Modal de Muestreo de Ensacadora (Acción) */}
            <EnsacadoraSamplingModal
                isOpen={isSamplingModalOpen}
                onClose={async () => {
                    setIsSamplingModalOpen(false);
                    setSamplingRevision((r) => r + 1);
                    await refreshHistory();
                    await refreshIncidents();
                }}
                order={activeSamplingOrder}
                warehouseBaggingMachines={warehouse_bagging_machines}
                stowageCount={activeSamplingOrder?.stowage_count || stowageCount}
                totalSamplesCount={activeSamplingOrder ? getTargetSamplesForRow(activeSamplingOrder) : 80}
                onSave={async () => {
                    setSamplingRevision((r) => r + 1);
                    await refreshHistory();
                }}
                hideSaveButton={Boolean(activeSamplingOrder?.transpaleo_from_order_id) || (!isEstibadorUser && !isSecondLotActive(activeSamplingOrder))}
                isEstibadorUser={isEstibadorUser}
                canRelease={
                    !isEstibadorUser &&
                    Boolean(activeSamplingOrder) &&
                    isRowEnvasado(activeSamplingOrder) &&
                    isVoBoApproved(activeSamplingOrder) &&
                    !isSamplingReleased(activeSamplingOrder)
                }
                onRelease={async () => {
                    if (!activeSamplingOrder) return;
                    await handleFinish(String(activeSamplingOrder.id), activeSamplingOrder.folio || "");
                }}
                onUnlockSuccess={async (newIncident) => {
                    setSamplingRevision((r) => r + 1);
                    await refreshHistory();
                    await refreshIncidents();
                    if (!isEstibadorUser) {
                        setIsSamplingModalOpen(false);
                        setActiveSamplingOrder(null);
                    }
                    if (newIncident) {
                        setIncidents((prev) => [newIncident, ...prev.filter((i) => i.id !== newIncident.id)]);
                    }
                    setActiveSamplingOrder((prev: any) =>
                        prev
                            ? {
                                  ...prev,
                                  is_sampling_blocked: false,
                                  sampling_status:
                                      (Array.isArray(prev.samples) ? prev.samples.length : 0) >= getTargetSamplesForRow(prev)
                                          ? "completed"
                                          : "in_progress",
                                  sampling_completed_at: null,
                                  sampling_unlock_count:
                                      newIncident?.unlock_count ?? ((prev.sampling_unlock_count || 0) + 1),
                              }
                            : prev
                    );
                }}
                onOpenPrintDocuments={handleOpenPrintModalFromSampling}
            />

            {/* Modal de Plan de Estiba (GLS-AP-FO-002) */}
            <StowagePlanModal
                isOpen={isStowageModalOpen}
                onClose={async () => {
                    setIsStowageModalOpen(false);
                    await refreshHistory();
                }}
                order={activeStowageOrder}
                isEstibadorUser={isEstibadorUser}
                hideSaveButton={isControlAlmacenRole || (isAdmin && !isEstibadorUser)}
                verifiers={verifiers}
                onSaved={async (updated) => {
                    if (updated) {
                        setActiveStowageOrder(updated);
                        if (isEstibadorUser || updated.lot_id || (updated as any).history_id) {
                            setHistory((prev) => {
                                const exists = prev.some((h) => String(h.id) === String(updated.id) || h.folio === updated.folio);
                                if (exists) {
                                    return prev.map((h) => (String(h.id) === String(updated.id) || h.folio === updated.folio ? { ...h, ...updated } : h));
                                }
                                return [updated, ...prev];
                            });
                        }
                    }
                    await refreshHistory();
                }}
                onApproveVoBo={(orderToApprove) => {
                    setIsStowageModalOpen(false);
                    handleApproveVoBo(orderToApprove);
                }}
            />

            {/* Modal de Asignación de Lote y Almacén para VoBo de Supervisión */}
            <Transition.Root show={isVoboModalOpen} as={Fragment}>
                <Dialog as="div" className="relative z-50" onClose={() => !isSubmittingVobo && setIsVoboModalOpen(false)}>
                    <Transition.Child
                        as={Fragment}
                        enter="ease-out duration-300"
                        enterFrom="opacity-0"
                        enterTo="opacity-100"
                        leave="ease-in duration-200"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" />
                    </Transition.Child>

                    <div className="fixed inset-0 z-10 overflow-y-auto">
                        <div className="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                            <Transition.Child
                                as={Fragment}
                                enter="ease-out duration-300"
                                enterFrom="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                                enterTo="opacity-100 translate-y-0 sm:scale-100"
                                leave="ease-in duration-200"
                                leaveFrom="opacity-100 translate-y-0 sm:scale-100"
                                leaveTo="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                            >
                                <Dialog.Panel className="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-lg border border-slate-200">
                                    {/* Header */}
                                    <div className="bg-gradient-to-r from-emerald-600 to-teal-700 px-6 py-4 text-white flex items-center justify-between">
                                        <div className="flex items-center gap-3">
                                            <div className="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center shadow-inner">
                                                <CheckCircle2 className="w-6 h-6 text-white" />
                                            </div>
                                            <div>
                                                <Dialog.Title as="h3" className="text-base font-black tracking-tight leading-tight">
                                                    {isSecondLotActive(voboTargetOrder)
                                                        ? `Asignar ${getSplitLotLabel(voboTargetOrder)} / Almacén (Completar Toneladas)`
                                                        : "Visto Bueno (VoBo) a Nota de Estiba"}
                                                </Dialog.Title>
                                                <p className="text-xs text-emerald-100 font-medium">
                                                    {isSecondLotActive(voboTargetOrder)
                                                        ? (isRowEnvasado(voboTargetOrder)
                                                            ? `Actualización para ${getSplitLotLabel(voboTargetOrder)} • Mantiene intacta la Nota de Estiba`
                                                            : `Actualización de Lote y Almacén para ${getSplitLotLabel(voboTargetOrder)} • Supervisión PROAGRO`)
                                                        : "Asignación de Lote y Almacén • Supervisión PROAGRO"}
                                                </p>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => setIsVoboModalOpen(false)}
                                            disabled={isSubmittingVobo}
                                            className="text-white/80 hover:text-white rounded-lg p-1.5 hover:bg-white/10 transition"
                                        >
                                            <X className="w-5 h-5" />
                                        </button>
                                    </div>

                                    {/* Body */}
                                    <div className="p-6 space-y-4">
                                        {/* Order Info Badge */}
                                        {voboTargetOrder && (
                                            <div className="bg-slate-50 border border-slate-200 rounded-xl p-3.5 flex flex-col gap-1.5 text-xs text-slate-700">
                                                <div className="flex items-center justify-between">
                                                    <span className="font-extrabold text-slate-900 text-sm">
                                                        Orden: {voboTargetOrder.folio || "N/A"}
                                                    </span>
                                                    <span className="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                        {voboTargetOrder.product || "N/A"}
                                                    </span>
                                                </div>
                                                <div className="flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-600">
                                                    <span><b>Operador:</b> {voboTargetOrder.operator || voboTargetOrder.operator_name || "N/A"}</span>
                                                    <span>•</span>
                                                    <span><b>Placas:</b> {voboTargetOrder.plates || voboTargetOrder.tractor_plate || "N/A"}</span>
                                                    {voboTargetOrder.stowage_count ? (
                                                        <>
                                                            <span>•</span>
                                                            <span className="text-emerald-700 font-bold"><b>Estibas:</b> {voboTargetOrder.stowage_count}</span>
                                                        </>
                                                    ) : null}
                                                </div>
                                            </div>
                                        )}

                                        <p className="text-xs text-slate-600 font-medium leading-relaxed">
                                            {isSecondLotActive(voboTargetOrder) ? (
                                                isRowEnvasado(voboTargetOrder) ? (
                                                    <>
                                                        Seleccione el <b>{getSplitLotLabel(voboTargetOrder)}</b> y el <b>número de almacén</b> (puede mantener el mismo almacén o cambiarlo). La <b>Nota de Estiba se mantiene intacta</b> y solo se actualiza el almacén y lote:
                                                    </>
                                                ) : (
                                                    <>
                                                        Seleccione el <b>{getSplitLotLabel(voboTargetOrder)}</b> y el <b>número de almacén</b> (puede mantener el mismo almacén o cambiarlo) para completar las toneladas programadas de la orden:
                                                    </>
                                                )
                                            ) : (
                                                <>
                                                    Para autorizar el <b>VoBo</b> y habilitar la toma de muestras de ensacadora, seleccione el <b>lote que cargará</b> y el <b>número de almacén</b>:
                                                </>
                                            )}
                                        </p>

                                        {/* Número de almacén (Automático según selección en Gestión de Embarques) */}
                                        <div>
                                            <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wide">
                                                Número de almacén <span className="text-rose-500">*</span>
                                            </label>
                                            <div className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-800 font-bold flex items-center justify-between">
                                                <span>{`Almacén ${normalizeWarehouseNumber(voboSelectedWarehouse) || selectedWarehouseId || 1}`}</span>
                                            </div>
                                        </div>

                                        {/* Cubículo si es Almacén 5 */}
                                        {normalizeWarehouseNumber(voboSelectedWarehouse) === 5 && (
                                            <div>
                                                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wide">
                                                    Cubículo (Almacén 5)
                                                </label>
                                                <input
                                                    type="text"
                                                    value={voboSelectedCubicle}
                                                    onChange={(e) => setVoboSelectedCubicle(e.target.value)}
                                                    placeholder="Ej. 5A, 5B, 5C..."
                                                    className="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-800 font-bold shadow-xs focus:border-emerald-500 focus:ring-emerald-500"
                                                />
                                            </div>
                                        )}

                                        {/* Lote que cargará (Filtrado por Almacén) */}
                                        <div>
                                            <div className="flex items-center justify-between mb-1.5">
                                                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Lote que cargará <span className="text-rose-500">*</span>
                                                </label>
                                            </div>
                                            <div className="relative">
                                                <select
                                                    value={voboSelectedLotId}
                                                    onChange={(e) => {
                                                        const lotId = e.target.value;
                                                        setVoboSelectedLotId(lotId);
                                                        const lot = lots.find((l) => l.id.toString() === lotId);
                                                        if (lot?.cubicle && normalizeWarehouseNumber(voboSelectedWarehouse) === 5) {
                                                            setVoboSelectedCubicle(lot.cubicle);
                                                        }
                                                    }}
                                                    className="w-full appearance-none rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 pr-10 text-xs text-slate-800 font-bold shadow-xs focus:border-emerald-500 focus:ring-emerald-500"
                                                >
                                                    <option value="">-- Seleccione el Lote que cargará --</option>
                                                    {filteredLotsForVoBo.map((lot) => (
                                                        <option key={lot.id} value={lot.id}>
                                                            {lot.folio} {lot.cubicle ? `(Cubículo ${lot.cubicle})` : ""} {lot.plant_origin ? `[${lot.plant_origin}]` : ""}
                                                        </option>
                                                    ))}
                                                </select>
                                                <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-slate-400">
                                                    <ChevronsUpDown className="w-4 h-4" />
                                                </div>
                                            </div>
                                            {filteredLotsForVoBo.length === 0 && (
                                                <p className="text-[11px] text-amber-600 mt-1 font-medium">
                                                    No se encontraron lotes registrados para {voboSelectedWarehouse || "este almacén"}.
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    {/* Footer */}
                                    <div className="bg-slate-50 px-6 py-4 flex flex-col sm:flex-row items-center justify-between gap-3 border-t border-slate-200">
                                        {isRowEnvasado(voboTargetOrder) ? (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const orderToReview = voboTargetOrder;
                                                    setIsVoboModalOpen(false);
                                                    handleOpenStowagePlan(orderToReview);
                                                }}
                                                className="w-full sm:w-auto px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50 transition shadow-xs flex items-center justify-center gap-1.5"
                                            >
                                                <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-700" />
                                                Revisar Nota Primero
                                            </button>
                                        ) : (
                                            <div />
                                        )}
                                        <div className="w-full sm:w-auto flex items-center gap-2 justify-end">
                                            <button
                                                type="button"
                                                onClick={() => setIsVoboModalOpen(false)}
                                                disabled={isSubmittingVobo}
                                                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:text-slate-800 hover:bg-slate-200/50 transition"
                                            >
                                                Cancelar
                                            </button>
                                            <button
                                                type="button"
                                                onClick={handleConfirmVoBo}
                                                disabled={isSubmittingVobo}
                                                className="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-md hover:shadow-lg transition flex items-center justify-center gap-2 disabled:opacity-50"
                                            >
                                                <CheckCircle2 className="w-4 h-4" />
                                                <span>
                                                    {isSubmittingVobo
                                                        ? "Guardando..."
                                                        : isSecondLotActive(voboTargetOrder)
                                                        ? `Guardar ${getSplitLotLabel(voboTargetOrder)} / Almacén`
                                                        : "Autorizar VoBo"}
                                                </span>
                                            </button>
                                        </div>
                                    </div>
                                </Dialog.Panel>
                            </Transition.Child>
                        </div>
                    </div>
                </Dialog>
            </Transition.Root>

            {/* Modal de Impresión de Documentos (GLS-AP-FO-003 y GLS-AP-FO-002) */}
            <ShipmentDocumentsPrintModal
                isOpen={isPrintModalOpen}
                onClose={() => setIsPrintModalOpen(false)}
                order={printOrderData}
                samples={printSamplesData}
            />
        </DashboardLayout>
    );
}
