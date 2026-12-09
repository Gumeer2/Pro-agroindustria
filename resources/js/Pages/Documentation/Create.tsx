import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, useForm, Link } from "@inertiajs/react";
import {
    Save,
    ArrowLeft,
    Check,
    ChevronsUpDown,
    Ship,
    Calendar,
    Hash,
    FileText,
    User,
    Truck,
    MapPin,
    Box,
    ShoppingCart,
    Search,
    Scan,
} from "lucide-react";
import { FormEventHandler, useState, Fragment, useEffect, useMemo, useRef } from "react";
import { Combobox, Transition } from "@headlessui/react";
import axios from "axios";
import Swal from "sweetalert2";
import QrScannerModal from "@/Components/QrScannerModal";
import OriginDropdown from "@/Components/OriginDropdown";
import DestinationDropdown from "@/Components/DestinationDropdown";

interface Client {
    id: number;
    business_name: string;
    rfc: string;
    address: string;
}
interface Product {
    id: number;
    name: string;
    code: string;
}
interface Vessel {
    id: string;
    name: string;
}
interface SalesOrder {
    id: number | string;
    folio: string;
    client_id: number;
    client?: Client;
    product_id: number;
    product?: Product;
    vessel_id?: string;
    vessel?: Vessel;
    balance?: number;
}

interface Operator {
    id: number;
    operator_name: string;
    transporter_line: string; // Empresa Transportista
    unit_type: string;
    tractor_plate: string;
    trailer_plate: string;
    economic_number: string;
    license: string;
    brand_model: string;
    access_denied?: boolean;
    is_authorized_in_plant?: boolean;
    surveillance_status?: string;
    surveillance_notes?: string;
    sales_order_id?: string;
    presentation?: string;
    programmed_tons?: string | number;
    sack?: string;
    type?: string;
    default_assignment_id?: number | string;
    sales_order?: {
        id: string;
        folio: string;
        balance: number | string;
        client_id: number;
        client_name?: string;
        rfc?: string;
        address?: string;
        product_name?: string;
        vessel_name?: string;
    } | null;
    assignments?: Array<{
        id: number;
        part_number?: number;
        trailer_plate?: string;
        sales_order_id: string;
        presentation: string;
        tm: number | string;
        sack?: string;
        type?: string;
        folio?: string;
        balance?: number | string;
        client_id?: number;
        client_name?: string;
        product_name?: string;
        is_documented?: boolean;
        documented_folio?: string;
    }>;
}

interface CatalogOption {
    id: number;
    name: string;
}

export default function Create({
    auth,
    clients,
    products,
    origins,
    destinations,
    sales_orders,
    default_folio,
    default_ammonia_folio,
    scale_operators,
    auto_operator_id,
    first_order_id,
}: {
    auth: any;
    clients: Client[];
    products: Product[];
    origins: CatalogOption[];
    destinations: CatalogOption[];
    sales_orders: SalesOrder[];
    default_folio: string;
    default_ammonia_folio?: string;
    scale_operators?: { id: number; name: string }[];
    auto_operator_id?: string | number | null;
    first_order_id?: string | null;
}) {
    const ammoniaDefaultFolio = default_ammonia_folio || `PA${new Date().getFullYear()}-AMO-0001`;
    const isAmmoniaSalesOrder = (so?: SalesOrder | null) => {
        if (!so) return false;
        const f = String(so.folio || "").toUpperCase();
        const p = String(so.product?.name || (so as any).product_name || "").toUpperCase();
        return f.startsWith("OV-AMO") || f.includes("-AMO") || p.includes("AMONIACO") || p.includes("AMONÍACO") || p.includes("NH3") || p.includes("SERVICIO DE CARGA");
    };
    const { data, setData, post, processing, errors } = useForm({
        folio: default_folio || "",
        sales_order_id: "", // Reference to OV
        date: new Date().toLocaleDateString('en-CA'), // Formats to YYYY-MM-DD in local time

        client_id: "",
        client_name: "",
        // RFC and Address removed from UI but kept in state if needed or null
        rfc: "",
        address: "",
        consigned_to: "", // New required field

        // Transporter Data
        operator_id: "", // For search
        transport_company: "",
        operator_name: "",
        unit_number: "", // Now "Economic Number" or similar? User said "Cambiar Unidad a Tipo de Unidad" but also "Unidad" (economic number?) stays?
        // Let's map: 
        // "Unidad" input -> displays unit_type
        // "Num Economico" -> economic_number
        unit_type: "",
        tractor_plate: "",
        trailer_plate: "",
        carta_porte: "", // Manual

        // Product Data
        product: "",
        presentation: "GRANEL", // Default
        sack_type: "", // 25, 50, 200, 500
        programmed_tons: "", // Manual now
        balance: "", // Auto-filled from OV
        origin_id: "" as string | number,
        destination_id: "" as string | number,
        destination: "",
        state: "",

        observations: "",
        documenter_name: auth.user.name,

        // Unused/Hidden
        sacks_count: "",
        shortage_balance: "",
        qr_code: "",
        license_number: "",
        status: "created",
        scale_name: "",
        scale_operator_id: "",
        economic_number: "",
        qr_fertinal: "",
        assignment_id: "" as string | number,
        first_order_id: first_order_id || "",
        cancel_after_create: false,
    });

    const [selectedOriginName, setSelectedOriginName] = useState<string>("");

    const resolvedOriginName = useMemo(() => {
        if (selectedOriginName) return selectedOriginName;
        const found = origins.find((o) => String(o.id) === String(data.origin_id));
        return found?.name || "";
    }, [selectedOriginName, origins, data.origin_id]);

    const showCancelOnCreateCheckbox = useMemo(() => {
        const folioUpper = String(data.folio || "").trim().toUpperCase();
        const isAmoFolio = /^PA\d{4}-AMO-/i.test(folioUpper) || folioUpper.includes("-AMO-");
        const isPemexCosoleacaque = resolvedOriginName.trim().toUpperCase().includes("PEMEX COSOLEACAQUE");
        return isAmoFolio && isPemexCosoleacaque;
    }, [data.folio, resolvedOriginName]);

    useEffect(() => {
        if (!showCancelOnCreateCheckbox && data.cancel_after_create) {
            setData("cancel_after_create", false);
        }
    }, [showCancelOnCreateCheckbox, data.cancel_after_create]);

    const [queryClient, setQueryClient] = useState("");
    const [qrInput, setQrInput] = useState(""); // Replaces queryOperator
    const [selectedOperator, setSelectedOperator] = useState<any>(null);
    const [operatorAssignments, setOperatorAssignments] = useState<any[]>([]);
    const [selectedAssignmentId, setSelectedAssignmentId] = useState<string | number>("");

    // En GRANEL no debe aparecer el tipo de saco en observaciones (solo en ENVASADO)
    useEffect(() => {
        if (data.presentation !== "ENVASADO" && /TIPO DE SACO:/i.test(data.observations || "")) {
            const cleaned = (data.observations || "")
                .replace(/\bTIPO DE SACO:\s*[^,\r\n;\.]+/gi, "")
                .replace(/\s{2,}/g, " ")
                .trim();
            setData("observations", cleaned);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.presentation, data.observations]);
    const [showQrScanner, setShowQrScanner] = useState(false);
    const [isProcessingQr, setIsProcessingQr] = useState(false);
    const [cartaPorteWarning, setCartaPorteWarning] = useState<string | null>(null);
    const [clientErrors, setClientErrors] = useState<Record<string, string>>({});

    const clearClientError = (field: string) => {
        setClientErrors((prev) => {
            if (!prev[field]) return prev;
            const next = { ...prev };
            delete next[field];
            return next;
        });
    };

    const isScanningRef = useRef(false);
    const lastScannedRef = useRef<{ text: string; time: number }>({ text: "", time: 0 });

    // QR Scan Handler (Used by both Camera and Physical Scanner)
    const handleQrScan = async (text: string | null) => {
        if (!text) return;
        const cleanRaw = text.trim();
        if (!cleanRaw) return;

        const now = Date.now();
        // Evitar que se dispare dos veces por doble Enter de pistola escáner, repetición de cámara o modal abierto
        if (
            isScanningRef.current ||
            isProcessingQr ||
            Swal.isVisible() ||
            (cleanRaw === lastScannedRef.current.text && now - lastScannedRef.current.time < 2000) ||
            (now - lastScannedRef.current.time < 800)
        ) {
            return;
        }

        isScanningRef.current = true;
        lastScannedRef.current = { text: cleanRaw, time: now };
        setIsProcessingQr(true);
        setQrInput("");
        setShowQrScanner(false);

        // Parse: support both "OP_EXIT 3" and "OP_EXIT 3|JUAN|..."
        // Also support "OP?EXIT" which can happen with bad keyboard layouts on scanners (US vs ES)
        let cleanText = cleanRaw;

        // Remove "OP_EXIT" prefix (any separator symbol from US/ES keyboard layouts) and handle pipes
        if (cleanText.toUpperCase().startsWith("OP")) {
            cleanText = cleanText.replace(/^OP[^A-Z0-9]*EXIT\s*/i, "");
        }

        // 2. If it contains pipes, take the first part
        if (cleanText.includes("|")) {
            cleanText = cleanText.split("|")[0].trim();
        }

        // Now cleanText should be just the ID (e.g., "3")

        try {
            const domProd = (typeof document !== "undefined" ? (document.querySelector('[name="product"]') as HTMLInputElement)?.value : "") || data.product || "";
            const domSoId = (typeof document !== "undefined" ? (document.querySelector('[name="sales_order_id"]') as HTMLSelectElement)?.value : "") || data.sales_order_id || "";
            const domFolio = (typeof document !== "undefined" ? (document.querySelector('[name="folio"]') as HTMLInputElement)?.value : "") || data.folio || "";

            // Search by ID first (assuming text is ID)
            const response = await axios.get(route("documentation.operators.search"), {
                params: {
                    q: cleanText,
                    sales_order_id: domSoId,
                    product: domProd,
                    folio: domFolio,
                },
            });

            const operators: Operator[] = response.data;
            // Try to find exact match by ID
            const exactMatch = operators.find((op: Operator) =>
                op.id.toString() === cleanText
            );

            const selectedOperator = exactMatch || operators[0];

            if (!selectedOperator) {
                Swal.fire({
                    icon: "error",
                    title: "Operador no encontrado",
                    text: `No se encontró ningún operador con el código: ${text} (ID extraído: ${cleanText})`,
                    confirmButtonText: "Entendido",
                    confirmButtonColor: "#4338ca",
                    background: "#ffffff",
                    color: "#172554",
                    backdrop: "rgba(15, 23, 42, 0.45)",
                });
                return;
            }

            if (selectedOperator.access_denied || selectedOperator.surveillance_status === "rejected") {
                const reason = selectedOperator.surveillance_notes ? `\n\nMotivo: ${selectedOperator.surveillance_notes}` : "";
                Swal.fire({
                    icon: "error",
                    title: "Acceso Denegado en Vigilancia",
                    text: `Este operador fue rechazado por el personal de vigilancia y control de acceso.${reason}`,
                    confirmButtonText: "Entendido",
                    confirmButtonColor: "#ef4444",
                    background: "#ffffff",
                    color: "#172554",
                    backdrop: "rgba(15, 23, 42, 0.45)",
                });
                return;
            }

            const isPipaUnit = String(selectedOperator.unit_type || "").toUpperCase().includes("PIPA");

            if (!selectedOperator.is_authorized_in_plant && !isPipaUnit) {
                const isPending = selectedOperator.surveillance_status === "pending";
                const message = isPending
                    ? `El operador está en estado PENDIENTE. Motivo: ${selectedOperator.surveillance_notes || 'Sin especificar'}. Por favor verifique con vigilancia antes de continuar.`
                    : "El operador debe autorizarse primero en el módulo de Vigilancia y Control de Acceso para permitir escanear el código QR. Por favor pase a escanear a Vigilancia.";

                Swal.fire({
                    icon: "warning",
                    title: isPending ? "PENDIENTE" : "Pase a escanear a Vigilancia",
                    text: message,
                    confirmButtonText: "Entendido",
                    confirmButtonColor: "#f59e0b",
                    background: "#ffffff",
                    color: "#172554",
                    backdrop: "rgba(15, 23, 42, 0.45)",
                });
                return;
            }

            const currentSo = data.sales_order_id
                ? sales_orders.find((s) => String(s.id) === String(data.sales_order_id))
                : null;
            const isCurrentAmmonia =
                isAmmoniaSalesOrder(currentSo) ||
                String(data.product || "").toUpperCase().includes("AMON") ||
                String(data.product || "").toUpperCase().includes("SERVICIO DE CARGA") ||
                String(data.folio || "").toUpperCase().includes("-AMO-");
            const isAmmoniaOperatorFlow = isPipaUnit || isCurrentAmmonia;

            // Validar si la unidad ya tiene todas sus asignaciones documentadas (aplica a todas las unidades con asignaciones, incluyendo FULL PIPA si tiene asignaciones)
            const hasAssignments = Boolean(selectedOperator.assignments && selectedOperator.assignments.length > 0);
            const shouldValidateAssignments = !isAmmoniaOperatorFlow || hasAssignments;
            const isFullUnit = Boolean(
                selectedOperator.unit_type && selectedOperator.unit_type.toUpperCase().includes('FULL')
            ) && (!isAmmoniaOperatorFlow || hasAssignments);

            const allAssignmentsDocumented = shouldValidateAssignments && hasAssignments && selectedOperator.assignments.every((a: any) => a.is_documented);

            if (shouldValidateAssignments && hasAssignments && (selectedOperator.all_documented || allAssignmentsDocumented)) {
                const folios = (selectedOperator.documented_folios && selectedOperator.documented_folios.length > 0)
                    ? selectedOperator.documented_folios.join(", ")
                    : (selectedOperator.assignments ? selectedOperator.assignments.map((a: any) => a.documented_folio).filter(Boolean).join(", ") : "");
                const foliosText = folios ? ` (Folios OE: <strong>${folios}</strong>)` : "";

                Swal.fire({
                    icon: "warning",
                    title: '<span style="font-size:22px; font-weight:800; color:#b45309;">Asignación Ya Documentada</span>',
                    html: `
                        <div style="text-align:left; color:#1f2937; font-size:15px; line-height:1.5;">
                            <p>El operador <strong>${selectedOperator.operator_name}</strong> ya cuenta con todas sus asignaciones documentadas con Orden de Embarque${foliosText}.</p>
                            <p style="margin-top:12px; color:#92400e; font-size:14px; background:#fffbeb; padding:10px; border-radius:8px; border:1px solid #fef3c7;">
                                ⚠️ <strong>No se puede documentar de nuevo esta unidad</strong> a menos que se le registre una nueva asignación pendiente en el sistema.
                            </p>
                        </div>
                    `,
                    confirmButtonText: "Entendido",
                    confirmButtonColor: "#4f46e5",
                    backdrop: "rgba(15, 23, 42, 0.45)",
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                });

                setData((prev) => ({
                    ...prev,
                    operator_id: "",
                    operator_name: "",
                    transport_company: "",
                    unit_type: "",
                    tractor_plate: "",
                    trailer_plate: "",
                    economic_number: "",
                    unit_number: "",
                    license_number: "",
                    sales_order_id: "",
                    client_id: "",
                    client_name: "",
                    rfc: "",
                    address: "",
                    product: "",
                    balance: "0",
                    assignment_id: "",
                    observations: "",
                    presentation: "GRANEL",
                    sack_type: "",
                    programmed_tons: "",
                }));
                setOperatorAssignments([]);
                setSelectedAssignmentId("");
                setSelectedOperator(null);
                return;
            }

            handleOperatorSelect(selectedOperator);

            // Aviso conciso de asignaciones activas ÚNICAMENTE si la unidad es FULL
            if (isFullUnit && selectedOperator.assignments && selectedOperator.assignments.length > 1) {
                if (!Swal.isVisible()) {
                    const ovBadges = selectedOperator.assignments
                        .map((a, idx) => {
                            const pNum = a.part_number || idx + 1;
                            const partLabel = isFullUnit
                                ? `${pNum === 1 ? "1ra Parte" : `${pNum}da Parte`}${a.trailer_plate ? ` (Rem. ${a.trailer_plate})` : ""}`
                                : `Asignación ${idx + 1}${a.trailer_plate ? ` (Rem. ${a.trailer_plate})` : ""}`;
                            const docBadge = a.is_documented
                                ? `<span style="background:#dcfce7; color:#166534; padding:2px 8px; border-radius:4px; font-size:11px; font-weight:800;">🔒 DOCUMENTADA (${a.documented_folio || "OE"})</span>`
                                : `<span style="background:#e0e7ff; color:#3730a3; padding:2px 8px; border-radius:4px; font-size:12px;">${a.presentation || "GRANEL"}</span>`;
                            return `<div style="background-color:${a.is_documented ? '#f1f5f9' : '#eef2ff'}; color:${a.is_documented ? '#64748b' : '#312e81'}; font-weight:700; padding:8px 14px; border-radius:8px; border:1.5px solid ${a.is_documented ? '#cbd5e1' : '#c7d2fe'}; font-size:15px; font-family:monospace; margin:5px 0; display:flex; align-items:center; justify-content:space-between; gap:8px;"><span>🚛 <strong>${partLabel}</strong> • 📦 ${a.folio || "OV"}</span> <span style="color:#047857; font-weight:800;">${Number(a.tm || 0).toFixed(2)} TM</span> ${docBadge}</div>`;
                        })
                        .join("");

                    Swal.fire({
                        icon: "info",
                        title: isFullUnit
                            ? '<span style="font-size:24px; font-weight:800; color:#1e1b4b;">Unidad FULL — Asignaciones Activas</span>'
                            : '<span style="font-size:24px; font-weight:800; color:#1e1b4b;">Asignaciones Activas del Operador</span>',
                        html: `
                            <div style="text-align:left; color:#1f2937;">
                                <p style="font-size:16px; line-height:1.5; margin-bottom:12px;">
                                    El operador <strong>${selectedOperator.operator_name}</strong> tiene <strong>${selectedOperator.assignments.length} asignaciones activas</strong> ligadas a su QR:
                                </p>
                                <div style="background:#f8fafc; padding:10px; border-radius:10px; border:1px solid #e2e8f0;">
                                    ${ovBadges}
                                </div>
                            </div>
                        `,
                        confirmButtonText: "Entendido",
                        confirmButtonColor: "#4f46e5",
                        backdrop: "rgba(15, 23, 42, 0.45)",
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                    });
                }
            }
        } catch (error) {
            console.error(error);
            Swal.fire({
                icon: "error",
                title: "Error",
                text: "Error al buscar operador via QR",
                confirmButtonColor: "#4338ca",
            });
        } finally {
            setIsProcessingQr(false);
            setTimeout(() => {
                isScanningRef.current = false;
            }, 600);
        }
    };

    // Handle physical scanner input (Enter or Tab key, reading directly from DOM value to avoid React state lag)
    const handleQrInputKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key === "Enter" || e.key === "Tab") {
            const currentVal = e.currentTarget.value.trim();
            if (currentVal) {
                e.preventDefault();
                e.stopPropagation();
                handleQrScan(currentVal);
            }
        }
    };

    // Filter Clients
    const filteredClients =
        queryClient === ""
            ? clients
            : clients.filter((client) =>
                client.business_name
                    .toLowerCase()
                    .replace(/\s+/g, "")
                    .includes(queryClient.toLowerCase().replace(/\s+/g, "")),
            );



    // Removed specific Search Operators Effect as we scan on Enter now

    // Si venimos de guardar la 1ra parte de un FULL, cargar en automático la 2da parte
    useEffect(() => {
        if (!auto_operator_id) return;
        const loadSecondPartOperator = async () => {
            try {
                const response = await axios.get(route("documentation.operators.search"), {
                    params: { q: String(auto_operator_id) },
                });
                const operators: Operator[] = response.data;
                const exactMatch = operators.find((op) => String(op.id) === String(auto_operator_id));
                const selectedOp = exactMatch || operators[0];
                if (selectedOp) {
                    handleOperatorSelect(selectedOp);
                    const isPipaOp = String(selectedOp.unit_type || "").toUpperCase().includes("PIPA");
                    const isFullOp = String(selectedOp.unit_type || "").toUpperCase().includes("FULL");
                    const trailerParts = String(selectedOp.trailer_plate || "").split("/").map((s) => s.trim()).filter(Boolean);
                    setData((prev) => ({
                        ...prev,
                        folio: isPipaOp ? ammoniaDefaultFolio : (default_folio || prev.folio),
                        carta_porte: "",
                        trailer_plate: (isFullOp && trailerParts.length > 1) ? trailerParts[1] : prev.trailer_plate,
                        first_order_id: first_order_id || prev.first_order_id,
                    }));
                    window.scrollTo({ top: 0, behavior: "smooth" });
                }
            } catch (err) {
                console.error("Error auto-loading 2nd part operator:", err);
            }
        };
        loadSecondPartOperator();
    }, [auto_operator_id, default_folio, first_order_id]);

    useEffect(() => {
        if (errors.carta_porte) {
            alert(errors.carta_porte);
        }
    }, [errors.carta_porte]);

    // Validate Carta Porte Uniqueness
    useEffect(() => {
        const checkCartaPorte = async () => {
            if (!data.carta_porte || !data.transport_company) {
                setCartaPorteWarning(null);
                return;
            }

            try {
                const response = await axios.get(route('documentation.check-carta-porte'), {
                    params: {
                        carta_porte: data.carta_porte,
                        transport_company: data.transport_company
                    }
                });

                if (response.data.exists) {
                    setCartaPorteWarning(`⚠️ La Carta Porte "${data.carta_porte}" ya está en uso por ${data.transport_company}.`);
                } else {
                    setCartaPorteWarning(null);
                }
            } catch (error) {
                console.error("Error checking Carta Porte:", error);
            }
        };

        const timeoutId = setTimeout(() => {
            checkCartaPorte();
        }, 500); // 500ms debounce

        return () => clearTimeout(timeoutId);
    }, [data.carta_porte, data.transport_company]);

    const handleClientSelect = (client: Client | null) => {
        if (!client) return;
        setData((data) => ({
            ...data,
            client_id: client.id.toString(),
            client_name: client.business_name,
            rfc: client.rfc || "",
            address: client.address || "",
        }));
    };

    const handleOperatorSelect = (operator: Operator | null) => {
        if (!operator) return;

        const currentSo = data.sales_order_id
            ? sales_orders.find((s) => String(s.id) === String(data.sales_order_id))
            : null;
        const isCurrentAmmonia =
            isAmmoniaSalesOrder(currentSo) ||
            String(data.product || "").toUpperCase().includes("AMON") ||
            String(data.product || "").toUpperCase().includes("SERVICIO DE CARGA") ||
            String(data.folio || "").toUpperCase().includes("-AMO-");
        const isPipaUnit = String(operator.unit_type || "").toUpperCase().includes("PIPA");
        const hasNonAmmoniaAssignment = Boolean(
            operator.assignments &&
            operator.assignments.some((a) => {
                const f = String(a.folio || "").toUpperCase();
                const p = String(a.product_name || "").toUpperCase();
                return !(f.startsWith("OV-AMO") || f.includes("-AMO") || p.includes("AMON") || p.includes("NH3") || p.includes("SERVICIO DE CARGA"));
            })
        );
        const isAmmoniaFlow = isPipaUnit && (isCurrentAmmonia || !hasNonAmmoniaAssignment);

        let defaultAsgId: string | number = "";
        let undocumentedCount = 0;

        if (operator.assignments && operator.assignments.length > 0) {
            setOperatorAssignments(operator.assignments);
            const firstUndocumented = operator.assignments.find((a) => !a.is_documented);
            undocumentedCount = operator.assignments.filter((a) => !a.is_documented).length;
            if (firstUndocumented) {
                defaultAsgId = firstUndocumented.id;
                setSelectedAssignmentId(defaultAsgId);
            } else {
                defaultAsgId = "";
                setSelectedAssignmentId("");
            }
        } else if (!isAmmoniaFlow && operator.sales_order_id) {
            setOperatorAssignments([
                {
                    id: "default",
                    sales_order_id: operator.sales_order_id,
                    presentation: operator.presentation,
                    tm: operator.programmed_tons,
                    sack: operator.sack,
                    folio: operator.sales_order?.folio,
                    trailer_plate: operator.trailer_plate,
                }
            ]);
            defaultAsgId = "default";
            setSelectedAssignmentId("default");
        } else {
            setOperatorAssignments([]);
            setSelectedAssignmentId("");
        }

        if (operator.assignments && operator.assignments.length > 0 && undocumentedCount === 0) {
            // No hay asignaciones pendientes disponibles para documentar
            return;
        }

        const autoFields: any = {
            assignment_id: defaultAsgId,
        };

        if (!isPipaUnit && isCurrentAmmonia) {
            autoFields.folio = default_folio || "";
            autoFields.sales_order_id = "";
            autoFields.client_id = "";
            autoFields.client_name = "";
            autoFields.rfc = "";
            autoFields.address = "";
            autoFields.product = "";
            autoFields.balance = "";
        }

        if (isAmmoniaFlow && !data.sales_order_id) {
            const ammoniaOrders = sales_orders.filter((s) => isAmmoniaSalesOrder(s));
            autoFields.folio = ammoniaDefaultFolio;
            if (ammoniaOrders.length === 1) {
                const onlyAmo = ammoniaOrders[0];
                autoFields.sales_order_id = String(onlyAmo.id);
                autoFields.client_id = onlyAmo.client_id ? String(onlyAmo.client_id) : "";
                autoFields.client_name = onlyAmo.client?.business_name || "";
                autoFields.rfc = onlyAmo.client?.rfc || "";
                autoFields.address = onlyAmo.client?.address || "";
                autoFields.product = onlyAmo.product?.name || "AMONIACO";
                autoFields.balance = onlyAmo.balance !== undefined ? String(onlyAmo.balance) : "0";
                autoFields.presentation = "GRANEL";
            }
        } else if (isCurrentAmmonia) {
            autoFields.folio = String(data.folio || "").toUpperCase().includes("-AMO-") ? data.folio : ammoniaDefaultFolio;
        }

        const hasOpAssignments = Boolean(operator.assignments && operator.assignments.length > 0);
        const activeAssignment = hasOpAssignments
            ? (operator.assignments!.find((a) => !a.is_documented) || null)
            : null;
        const targetSoId = (hasOpAssignments || !isAmmoniaFlow)
            ? (activeAssignment?.sales_order_id || operator.sales_order_id || "").toString()
            : "";

        // Auto-llenar campos si el operador tiene Orden de Venta asignada
        if (targetSoId) {
            const matchedSo = sales_orders.find((s) => s.id.toString() === targetSoId);

            autoFields.sales_order_id = targetSoId;

            // Cliente
            const clientName = matchedSo?.client?.business_name || operator.sales_order?.client_name || "";
            const clientId = matchedSo?.client_id?.toString() || operator.sales_order?.client_id?.toString() || "";
            const rfc = matchedSo?.client?.rfc || operator.sales_order?.rfc || "";
            const address = matchedSo?.client?.address || operator.sales_order?.address || "";
            if (clientId) autoFields.client_id = clientId;
            if (clientName) autoFields.client_name = clientName;
            if (rfc) autoFields.rfc = rfc;
            if (address) autoFields.address = address;

            // Producto
            const productName = matchedSo?.product?.name || operator.sales_order?.product_name || "";
            if (productName) autoFields.product = productName;

            // Saldo OV (TM)
            const balanceVal = matchedSo?.balance !== undefined 
                ? String(matchedSo.balance) 
                : (operator.sales_order?.balance !== undefined ? String(operator.sales_order.balance) : "0");
            autoFields.balance = balanceVal;

            // Presentación y detalles de la asignación activa
            const activeAsg = (operator.assignments && operator.assignments.length > 0)
                ? (operator.assignments.find((a) => !a.is_documented) || operator.assignments[0])
                : null;
            const effectivePres = (activeAsg?.presentation || operator.presentation || "GRANEL").toUpperCase();
            autoFields.presentation = effectivePres;

            if (effectivePres === "ENVASADO") {
                const sackDigits = (activeAsg?.sack || operator.sack || "").replace(/[^0-9]/g, "");
                autoFields.sack_type = sackDigits || "25";
            } else {
                autoFields.sack_type = "";
            }

            // Ton. Programadas
            const effectiveTm = (activeAsg?.tm !== undefined && activeAsg?.tm !== null && activeAsg?.tm !== "")
                ? activeAsg.tm
                : operator.programmed_tons;
            if (effectiveTm !== undefined && effectiveTm !== null && effectiveTm !== "") {
                autoFields.programmed_tons = String(effectiveTm);
            }

            // Remolque
            if (activeAsg?.trailer_plate) {
                autoFields.trailer_plate = activeAsg.trailer_plate;
            }

            // Observaciones con buque y tipo de saco si aplica
            const vesselName = matchedSo?.vessel?.name || operator.sales_order?.vessel_name;
            const vesselObs = vesselName ? `PRODUCTO PROPIEDAD DE ${clientName}, PROVENIENTE DEL BUQUE "${vesselName}".` : "";
            const isEnvasado = effectivePres === "ENVASADO";
            const sackTypeVal = isEnvasado ? (activeAsg?.type || activeAsg?.sack || operator.type || operator.sack || "") : "";
            const sackObs = sackTypeVal ? `TIPO DE SACO: ${sackTypeVal.toUpperCase()}` : "";
            const combinedObs = [vesselObs, sackObs].filter(Boolean).join(" ");
            if (combinedObs) {
                autoFields.observations = combinedObs;
            }
        }

        setSelectedOperator(operator);
        setData((data) => ({
            ...data,
            operator_id: operator.id.toString(),
            operator_name: operator.operator_name,
            transport_company: operator.transporter_line,
            unit_type: operator.unit_type,
            tractor_plate: operator.tractor_plate,
            trailer_plate: operator.trailer_plate,
            economic_number: operator.economic_number || "S/N",
            unit_number: operator.brand_model || operator.unit_type || "TRACTOCAMION", // Map Brand/Model to Unit Number
            license_number: operator.license || "S/L", // Map License
            ...autoFields,
        }));
        setQrInput(""); // Clear the search/scan field once selected
    };

    const applyOperatorAssignment = (assignment: any) => {
        if (!assignment || assignment.is_documented) return;
        setSelectedAssignmentId(assignment.id || "");
        const soId = assignment.sales_order_id?.toString() || "";
        const so = sales_orders.find((s) => s.id.toString() === soId);
        if (!so) {
            setData((prev) => ({
                ...prev,
                assignment_id: assignment.id || "",
                trailer_plate: assignment.trailer_plate || prev.trailer_plate,
            }));
            return;
        }

        const vesselObs = so.vessel
            ? `PRODUCTO PROPIEDAD DE ${so.client?.business_name || ""}, PROVENIENTE DEL BUQUE "${so.vessel.name}".`
            : "";

        const isEnvasado = (assignment.presentation || "").toUpperCase() === "ENVASADO";
        const sackTypeVal = isEnvasado ? (assignment.type || assignment.sack || "") : "";
        const sackObs = sackTypeVal ? `TIPO DE SACO: ${sackTypeVal.toUpperCase()}` : "";
        const finalObservations = [vesselObs, sackObs].filter(Boolean).join(" ");

        setData((prev) => ({
            ...prev,
            assignment_id: assignment.id || "",
            sales_order_id: soId,
            client_id: so.client_id.toString(),
            client_name: so.client?.business_name || "",
            rfc: so.client?.rfc || "",
            address: so.client?.address || "",
            product: so.product?.name || "",
            balance: so.balance ? so.balance.toString() : "0",
            observations: finalObservations,
            presentation: assignment.presentation ? assignment.presentation.toUpperCase() : prev.presentation,
            sack_type: isEnvasado ? (assignment.sack ? assignment.sack.replace(/[^0-9]/g, "") : prev.sack_type) : "",
            programmed_tons: assignment.tm ? String(assignment.tm) : prev.programmed_tons,
            trailer_plate: assignment.trailer_plate || prev.trailer_plate,
        }));
    };

    const handleSalesOrderSelect = (
        e: React.ChangeEvent<HTMLSelectElement>,
    ) => {
        const soId = e.target.value;
        const so = sales_orders.find((s) => s.id.toString() === soId);

        if (so) {
            const matchAssignment =
                operatorAssignments.find(
                    (a) => !a.is_documented && a.sales_order_id?.toString() === soId.toString()
                ) ||
                operatorAssignments.find(
                    (a) => a.sales_order_id?.toString() === soId.toString()
                );
            if (matchAssignment?.id && !matchAssignment.is_documented) {
                setSelectedAssignmentId(matchAssignment.id);
            }

            const vesselObs = so.vessel
                ? `PRODUCTO PROPIEDAD DE ${so.client?.business_name || ""}, PROVENIENTE DEL BUQUE "${so.vessel.name}".`
                : "";

            const isEnvasado = matchAssignment ? (matchAssignment.presentation || "").toUpperCase() === "ENVASADO" : data.presentation === "ENVASADO";
            const sackTypeVal = isEnvasado ? (matchAssignment?.type || matchAssignment?.sack || "") : "";
            const sackObs = sackTypeVal ? `TIPO DE SACO: ${sackTypeVal.toUpperCase()}` : "";
            const finalObservations = [vesselObs, sackObs].filter(Boolean).join(" ");

            const isAmo = isAmmoniaSalesOrder(so);

            if (isAmo && data.unit_type && !String(data.unit_type).toUpperCase().includes("PIPA")) {
                Swal.fire({
                    icon: "warning",
                    title: "Unidad no compatible",
                    text: `La unidad ${data.unit_type} no puede cargar Amoniaco. Esta Orden de Venta es exclusiva para unidades PIPA o FULL PIPA.`,
                    confirmButtonColor: "#4f46e5",
                });
                return;
            }

            setData((data) => ({
                ...data,
                folio: isAmo
                    ? (String(data.folio || "").toUpperCase().includes("-AMO-") ? data.folio : ammoniaDefaultFolio)
                    : (String(data.folio || "").toUpperCase().includes("-AMO-") ? (default_folio || "") : data.folio),
                assignment_id: matchAssignment?.id || data.assignment_id,
                sales_order_id: soId,
                client_id: so.client_id.toString(),
                client_name: so.client?.business_name || "",
                rfc: so.client?.rfc || "",
                address: so.client?.address || "",
                product: so.product?.name || "",
                balance: so.balance ? so.balance.toString() : "0",
                observations: finalObservations,
                presentation: isAmo ? "GRANEL" : (matchAssignment?.presentation ? matchAssignment.presentation.toUpperCase() : data.presentation),
                sack_type: isAmo ? "" : (matchAssignment?.sack ? matchAssignment.sack.replace(/[^0-9]/g, "") : data.sack_type),
                programmed_tons: matchAssignment?.tm ? String(matchAssignment.tm) : (matchAssignment ? "" : data.programmed_tons),
                trailer_plate: matchAssignment?.trailer_plate || data.trailer_plate,
            }));
        } else {
            setData((data) => ({
                ...data,
                sales_order_id: "",
                client_id: "",
                client_name: "",
                rfc: "",
                address: "",
                product: "",
                balance: "",
                observations: "",
                programmed_tons: "",
            }));
        }
    };

    // Solo mostrar las Órdenes de Venta que tiene asignadas (y pendientes de documentar) el operador escaneado, además de las OV de Amoniaco (solo si la unidad es PIPA / FULL PIPA)
    const filteredSalesOrders = useMemo(() => {
        if (!data.operator_id) {
            return sales_orders;
        }

        const isPipaUnit = String(data.unit_type || "").toUpperCase().includes("PIPA");

        const activeAsgs = operatorAssignments.some((a) => !a.is_documented)
            ? operatorAssignments.filter((a) => !a.is_documented)
            : operatorAssignments;

        const list = sales_orders.filter((so) =>
            (isPipaUnit && isAmmoniaSalesOrder(so)) ||
            activeAsgs.some((a) => a.sales_order_id?.toString() === so.id.toString()) ||
            (data.sales_order_id && so.id.toString() === data.sales_order_id.toString() && (isPipaUnit || !isAmmoniaSalesOrder(so)))
        );

        activeAsgs.forEach((a) => {
            if (a.sales_order_id && !list.some((so) => so.id.toString() === a.sales_order_id.toString())) {
                list.push({
                    id: a.sales_order_id,
                    folio: a.folio || `OV-${a.sales_order_id}`,
                    client_id: a.client_id || 0,
                    product_id: 0,
                    balance: a.balance || 0,
                });
            }
        });

        if (list.length > 0) return list;
        return isPipaUnit ? sales_orders : sales_orders.filter((so) => !isAmmoniaSalesOrder(so));
    }, [data.operator_id, data.unit_type, data.sales_order_id, sales_orders, operatorAssignments]);

    const validateForm = () => {
        const missing: string[] = [];
        const errorsMap: Record<string, string> = {};

        // 1. Información General & Cliente
        if (!data.folio || !data.folio.trim()) {
            missing.push("Folio O.E.");
            errorsMap.folio = "El folio es obligatorio";
        }
        if (!data.date) {
            missing.push("Fecha");
            errorsMap.date = "La fecha es obligatoria";
        }
        if (!data.sales_order_id) {
            missing.push("Vincular a Orden de Venta (OV)");
            errorsMap.sales_order_id = "Seleccione una Orden de Venta";
        }
        if (!data.client_id && !data.client_name) {
            missing.push("Cliente");
            errorsMap.client_name = "El cliente es obligatorio";
        }
        if (!data.consigned_to || !data.consigned_to.trim()) {
            missing.push("Consignar a");
            errorsMap.consigned_to = "El consignatario es obligatorio";
        }

        // 2. Datos del Transportista
        if (!data.operator_name || !data.operator_name.trim()) {
            missing.push("Nombre del Operador");
            errorsMap.operator_name = "El nombre del operador es obligatorio";
        }
        if (!data.transport_company || !data.transport_company.trim()) {
            missing.push("Empresa Transportista");
            errorsMap.transport_company = "La empresa transportista es obligatoria";
        }
        if (!data.carta_porte || !data.carta_porte.trim()) {
            missing.push("Carta Porte");
            errorsMap.carta_porte = "La carta porte es obligatoria";
        }
        if (!data.unit_type || !data.unit_type.trim()) {
            missing.push("Tipo de Unidad");
            errorsMap.unit_type = "El tipo de unidad es obligatorio";
        }
        if (!data.tractor_plate || !data.tractor_plate.trim()) {
            missing.push("Placas Tractor");
            errorsMap.tractor_plate = "Las placas del tractor son obligatorias";
        }
        if (!data.trailer_plate || !data.trailer_plate.trim()) {
            missing.push("Placas Remolque (o S/R)");
            errorsMap.trailer_plate = "Las placas de remolque son obligatorias (indique placas o S/R)";
        }
        if (!data.economic_number || !data.economic_number.trim()) {
            missing.push("Número Económico");
            errorsMap.economic_number = "El número económico es obligatorio";
        }
        if (!data.license_number || !data.license_number.trim()) {
            missing.push("Licencia");
            errorsMap.license_number = "La licencia es obligatoria";
        }
        if (!data.unit_number || !data.unit_number.trim()) {
            const fallbackUnit = data.unit_type?.trim() || "TRACTOCAMION";
            data.unit_number = fallbackUnit;
        }

        // 3. Detalle del Embarque
        if (!data.product || !data.product.trim()) {
            missing.push("Producto");
            errorsMap.product = "El producto es obligatorio";
        }
        if (!data.presentation || !data.presentation.trim()) {
            missing.push("Presentación");
            errorsMap.presentation = "La presentación es obligatoria";
        }
        if (data.presentation === "ENVASADO" && (!data.sack_type || !data.sack_type.trim())) {
            missing.push("Tamaño de Saco");
            errorsMap.sack_type = "Seleccione el tamaño de saco";
        }
        if (!data.origin_id) {
            missing.push("Origen");
            errorsMap.origin_id = "Seleccione un origen";
        }
        if (!data.programmed_tons || isNaN(Number(data.programmed_tons)) || Number(data.programmed_tons) <= 0) {
            missing.push("Ton. Programadas (mayor a 0)");
            errorsMap.programmed_tons = "El tonelaje programado debe ser mayor a 0";
        }
        if (!data.destination_id && (!data.destination || !data.destination.trim())) {
            missing.push("Destino");
            errorsMap.destination_id = "Seleccione un destino";
        }
        if (!data.state || !data.state.trim()) {
            missing.push("Estado");
            errorsMap.state = "Seleccione el estado de destino";
        }

        // 4. Báscula
        if (!data.scale_operator_id) {
            missing.push("Báscula");
            errorsMap.scale_operator_id = "Debe seleccionar un operador de báscula";
        }

        return {
            isValid: missing.length === 0,
            missing,
            errorsMap,
            firstField: missing.length > 0 ? Object.keys(errorsMap)[0] : undefined,
        };
    };

    const runSubmit = () => {
        // Strict Block: Do not allow submission if there's a duplicate Carta Porte warning
        if (cartaPorteWarning) {
            Swal.fire({
                icon: "error",
                title: "Carta Porte Duplicada",
                text: cartaPorteWarning + "\n\nDebe corregir la Carta Porte antes de guardar.",
                confirmButtonColor: "#dc2626",
            });
            return;
        }

        const validation = validateForm();
        if (!validation.isValid) {
            setClientErrors(validation.errorsMap);
            if (validation.firstField) {
                const el = document.querySelector(`[name="${validation.firstField}"]`) as HTMLElement;
                if (el) {
                    el.focus();
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
            return;
        }

        const isPipaUnit = Boolean(
            (data.unit_type && data.unit_type.toUpperCase().includes("PIPA")) ||
            (selectedOperator?.unit_type && selectedOperator.unit_type.toUpperCase().includes("PIPA"))
        );

        if (selectedOperator && !selectedOperator.is_authorized_in_plant && !isPipaUnit) {
            const isPending = selectedOperator.surveillance_status === "pending";
            const message = isPending
                ? `El operador está en estado PENDIENTE. Motivo: ${selectedOperator.surveillance_notes || "Sin especificar"}. Por favor verifique con vigilancia antes de continuar.`
                : "El operador debe autorizarse primero en el módulo de Vigilancia y Control de Acceso para permitir documentar. Por favor pase a escanear a Vigilancia.";

            Swal.fire({
                icon: "warning",
                title: isPending ? "PENDIENTE" : "Pase a escanear a Vigilancia",
                text: message,
                confirmButtonText: "Entendido",
                confirmButtonColor: "#f59e0b",
                background: "#ffffff",
                color: "#172554",
                backdrop: "rgba(15, 23, 42, 0.45)",
            });
            return;
        }

        const currentSoSubmit = data.sales_order_id
            ? sales_orders.find((s) => String(s.id) === String(data.sales_order_id))
            : null;
        const isCurrentAmmoniaSubmit =
            isAmmoniaSalesOrder(currentSoSubmit) ||
            String(data.product || "").toUpperCase().includes("AMON") ||
            String(data.product || "").toUpperCase().includes("SERVICIO DE CARGA") ||
            String(data.folio || "").toUpperCase().includes("-AMO-");

        // Bloqueo estricto: No permitir guardar si la asignación seleccionada ya está documentada o no hay asignaciones pendientes
        const shouldValidateAssignmentsOnSubmit = (!isPipaUnit && !isCurrentAmmoniaSubmit) || operatorAssignments.length > 0;

        if (shouldValidateAssignmentsOnSubmit && operatorAssignments.length > 0) {
            const currentAsg = operatorAssignments.find((a) => String(a.id) === String(data.assignment_id || selectedAssignmentId));
            if (currentAsg && currentAsg.is_documented) {
                Swal.fire({
                    icon: "error",
                    title: "Asignación Ya Documentada",
                    text: `Esta asignación (${currentAsg.documented_folio || "OE"}) ya fue documentada previamente. No se puede generar otra Orden de Embarque para esta asignación.`,
                    confirmButtonColor: "#dc2626",
                });
                return;
            }

            const pending = operatorAssignments.filter((a) => !a.is_documented);
            if (pending.length === 0) {
                Swal.fire({
                    icon: "error",
                    title: "Sin Asignaciones Pendientes",
                    text: "Todas las asignaciones de este operador ya han sido documentadas con Orden de Embarque. No se puede crear una nueva OE a menos que tenga otra asignación pendiente registrada.",
                    confirmButtonColor: "#dc2626",
                });
                return;
            }
        }

        setClientErrors({});
        post(route("documentation.store"), {
            onError: (errs) => {
                const errorList = Object.values(errs).flat();
                Swal.fire({
                    icon: "error",
                    title: "Error al Guardar la Orden",
                    html: `
                        <div style="text-align: left; font-size: 14px;">
                            <p>No se pudo guardar la orden debido a los siguientes errores:</p>
                            <ul style="margin-top: 8px; list-style-type: disc; padding-left: 20px; color: #dc2626; font-weight: 600;">
                                ${errorList.map((err) => `<li>${err}</li>`).join("")}
                            </ul>
                        </div>
                    `,
                    confirmButtonColor: "#dc2626",
                    confirmButtonText: "Entendido",
                });
            },
        });
    };

    const handleFormKeyDown = (e: React.KeyboardEvent<HTMLFormElement>) => {
        if (e.key === 'Enter') {
            const target = e.target as HTMLElement;
            // Permitir Enter para saltos de línea dentro de textarea
            if (target.tagName === 'TEXTAREA') {
                return;
            }
            // Si el foco está en el input de escaneo QR, su propio onKeyDown (handleQrInputKeyDown) lo procesa
            if (target.getAttribute('data-qr-input') === 'true' || target.id === 'qr-input') {
                return;
            }

            e.preventDefault();
            e.stopPropagation();

            // Al presionar Enter, validar que todo esté completo antes de enviar a imprimir
            runSubmit();
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        runSubmit();
    };

    return (
        <DashboardLayout user={auth.user} header="Nueva Orden de Embarque">
            <Head title="Crear Orden de Embarque" />

            <div className="max-w-5xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
                <div className="mb-6">
                    <Link
                        href={route("documentation.orders.index")}
                        className="text-gray-500 hover:text-gray-900 flex items-center text-sm font-medium transition-colors"
                    >
                        <ArrowLeft className="w-4 h-4 mr-1" />
                        Volver al historial
                    </Link>
                </div>

                <div className="bg-white rounded-2xl shadow-xl overflow-hidden border border-gray-100">
                    <div className="bg-gradient-to-r from-indigo-800 to-indigo-900 px-8 py-6 flex items-center justify-between">
                        <div className="flex items-center">
                            <div className="p-2 bg-indigo-700 rounded-lg mr-3 shadow-inner">
                                <Ship className="w-6 h-6 text-white" />
                            </div>
                            <div>
                                <h3 className="text-white font-bold text-xl">
                                    Nueva Orden de Embarque
                                </h3>
                                <p className="text-indigo-200 text-sm">
                                    Documentación y salida de mercancía
                                </p>
                            </div>
                        </div>
                    </div>

                    <form noValidate onSubmit={submit} onKeyDown={handleFormKeyDown} className="p-8">
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-6">
                            {/* SECTION: Información General */}
                            <div className="md:col-span-2">
                                <h4 className="text-gray-900 font-bold mb-4 flex items-center text-lg border-b pb-2">
                                    <FileText className="w-5 h-5 mr-2 text-indigo-600" />
                                    Información General
                                </h4>
                            </div>

                            <div className="relative">
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Folio O.E. <span className="text-red-500">*</span>
                                </label>
                                <div className="relative">
                                    <input
                                        name="folio"
                                        type="text"
                                        value={data.folio}
                                        onChange={(e) => {
                                            setData("folio", e.target.value);
                                            clearClientError("folio");
                                        }}
                                        className={`w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 pl-10 font-bold ${(clientErrors.folio || errors.folio) ? 'border-red-500 bg-red-50 text-red-900' : 'text-gray-700'}`}
                                    />
                                    <Hash className={`w-5 h-5 absolute left-3 top-2.5 ${(clientErrors.folio || errors.folio) ? 'text-red-400' : 'text-gray-400'}`} />
                                </div>
                                {(clientErrors.folio || errors.folio) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.folio || errors.folio}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Fecha <span className="text-red-500">*</span>
                                </label>
                                <div className="relative">
                                    <input
                                        name="date"
                                        type="date"
                                        value={data.date}
                                        onChange={(e) => {
                                            setData("date", e.target.value);
                                            clearClientError("date");
                                        }}
                                        className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 pl-10 ${(clientErrors.date || errors.date) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                    />
                                    <Calendar className="w-5 h-5 text-gray-400 absolute left-3 top-2.5" />
                                </div>
                                {(clientErrors.date || errors.date) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.date || errors.date}</span>}
                            </div>

                            <div className="md:col-span-2">
                                {(() => {
                                    const isFull = Boolean((data.unit_type || selectedOperator?.unit_type || "").toUpperCase().includes('FULL'));
                                    return (
                                        <>
                                            <div className="flex items-center justify-between mb-1">
                                                <label className="block text-sm font-bold text-gray-700">
                                                    Vincular a Orden de Venta (OV) <span className="text-red-500">*</span>
                                                </label>
                                                {isFull && operatorAssignments.length > 1 && (
                                                    <span className="text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2.5 py-0.5 rounded-full flex items-center gap-1">
                                                        <span>📦</span> {operatorAssignments.length} asignaciones activas
                                                    </span>
                                                )}
                                            </div>

                                            {isFull && operatorAssignments.length > 1 && (
                                                <div className="mb-3 p-3 bg-indigo-50/70 border border-indigo-200 rounded-xl space-y-2">
                                                    <span className="text-xs font-extrabold text-indigo-900 uppercase block">
                                                        Seleccione la parte / asignación a documentar (Unidad FULL):
                                                    </span>
                                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                        {operatorAssignments.map((asg, idx) => {
                                                            const isDocumented = Boolean(asg.is_documented);
                                                            const isActiveAsg = !isDocumented && String(selectedAssignmentId) === String(asg.id);
                                                            const pNum = asg.part_number || idx + 1;
                                                            const partLabel = pNum === 1 ? "Asignación 1 (1ra Parte)" : `Asignación ${pNum} (${pNum}da Parte)`;
                                                            return (
                                                                <button
                                                                    key={asg.id || idx}
                                                                    type="button"
                                                                    disabled={isDocumented}
                                                                    onClick={() => {
                                                                        if (!isDocumented) {
                                                                            applyOperatorAssignment(asg);
                                                                        }
                                                                    }}
                                                                    className={`p-2.5 rounded-lg border text-left transition-all flex flex-col justify-between gap-1 ${
                                                                        isDocumented
                                                                            ? "bg-gray-100 text-gray-400 border-gray-300 cursor-not-allowed opacity-75"
                                                                            : isActiveAsg
                                                                                ? "bg-indigo-600 text-white border-indigo-700 shadow-md ring-2 ring-indigo-300"
                                                                                : "bg-white text-gray-800 border-indigo-200 hover:bg-indigo-100/60"
                                                                    }`}
                                                                >
                                                                    <div className="flex items-center justify-between gap-2 text-xs font-black uppercase">
                                                                        <span>{isDocumented ? "🔒" : "🚛"} {partLabel}</span>
                                                                        <div className="flex items-center gap-1">
                                                                            {isDocumented && (
                                                                                <span className="font-mono px-1.5 py-0.5 rounded text-[10px] bg-emerald-100 text-emerald-800 border border-emerald-300 font-extrabold">
                                                                                    YA DOCUMENTADA {asg.documented_folio ? `(${asg.documented_folio})` : ""}
                                                                                </span>
                                                                            )}
                                                                            {asg.trailer_plate && (
                                                                                <span
                                                                                    className={`font-mono px-1.5 py-0.5 rounded text-[10.5px] ${
                                                                                        isDocumented
                                                                                            ? "bg-gray-200 text-gray-600 border border-gray-300"
                                                                                            : isActiveAsg
                                                                                                ? "bg-white/20 text-white"
                                                                                                : "bg-indigo-50 text-indigo-900 border border-indigo-200"
                                                                                    }`}
                                                                                >
                                                                                    Rem: {asg.trailer_plate}
                                                                                </span>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                    <div className="flex items-center justify-between gap-2 text-xs font-semibold">
                                                                        <span className="font-mono">OV: {asg.folio || "OV"}</span>
                                                                        <span
                                                                            className={
                                                                                isDocumented
                                                                                    ? "text-gray-500 font-bold"
                                                                                    : isActiveAsg
                                                                                        ? "text-emerald-200 font-black"
                                                                                        : "text-emerald-700 font-black"
                                                                            }
                                                                        >
                                                                            {asg.presentation || "GRANEL"} • {Number(asg.tm || 0).toFixed(2)} TM
                                                                        </span>
                                                                    </div>
                                                                </button>
                                                            );
                                                        })}
                                                    </div>
                                                </div>
                                            )}
                                        </>
                                    );
                                })()}
                                <div className="relative">
                                    <select
                                        name="sales_order_id"
                                        required
                                        value={data.sales_order_id}
                                        onChange={(e) => {
                                            handleSalesOrderSelect(e);
                                            clearClientError("sales_order_id");
                                            clearClientError("client_name");
                                            clearClientError("product");
                                        }}
                                        className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 pl-10 bg-white font-bold ${(clientErrors.sales_order_id || errors.sales_order_id) ? 'border-red-500 bg-red-50 text-red-900 ring-1 ring-red-500' : 'border-gray-300'}`}
                                    >
                                        <option value="">
                                            {data.operator_id && filteredSalesOrders.length === 0
                                                ? "-- Operador sin órdenes asignadas --"
                                                : "-- Seleccionar OV Obligatorio --"}
                                        </option>
                                        {filteredSalesOrders.map((so) => (
                                            <option key={so.id} value={so.id}>
                                                {so.folio}
                                            </option>
                                        ))}
                                    </select>
                                    <ShoppingCart className="w-5 h-5 text-indigo-400 absolute left-3 top-2.5" />
                                </div>
                                {(clientErrors.sales_order_id || errors.sales_order_id) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.sales_order_id || errors.sales_order_id}</span>}
                            </div>

                            {/* SECTION: Datos del Cliente */}
                            <div className="md:col-span-2 mt-4">
                                <h4 className="text-gray-900 font-bold text-lg border-b pb-2 mb-4 flex items-center">
                                    <User className="w-5 h-5 mr-2 text-indigo-600" />
                                    Datos del Cliente
                                </h4>
                            </div>

                            <div className="md:col-span-1">
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Cliente <span className="text-red-500">*</span>
                                </label>
                                {data.sales_order_id ? (
                                    <div className="relative">
                                        <input
                                            name="client_name"
                                            type="text"
                                            value={data.client_name}
                                            readOnly
                                            className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 pl-10 bg-gray-100 font-bold text-gray-700 cursor-not-allowed ${(clientErrors.client_name || errors.client_name) ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300'}`}
                                        />
                                        <User className="w-5 h-5 text-gray-400 absolute left-3 top-2.5" />
                                    </div>
                                ) : (
                                    <Combobox onChange={(client) => {
                                        handleClientSelect(client);
                                        clearClientError("client_name");
                                    }}>
                                        <div className="relative">
                                            <div className={`relative w-full cursor-default overflow-hidden rounded-lg border bg-white text-left shadow-sm focus:outline-none focus:ring-1 focus:ring-indigo-500 sm:text-sm ${(clientErrors.client_name || errors.client_name) ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300'}`}>
                                                <Combobox.Input
                                                    name="client_name"
                                                    className="w-full border-none py-2.5 pl-10 pr-10 text-sm leading-5 text-gray-900 focus:ring-0"
                                                    onChange={(event) => setQueryClient(event.target.value)}
                                                    displayValue={() => data.client_name}
                                                    placeholder="Buscar Cliente..."
                                                />
                                                <div className="absolute inset-y-0 left-0 flex items-center pl-3">
                                                    <User className="w-5 h-5 text-gray-400" />
                                                </div>
                                                <Combobox.Button className="absolute inset-y-0 right-0 flex items-center pr-2">
                                                    <ChevronsUpDown className="h-5 w-5 text-gray-400" aria-hidden="true" />
                                                </Combobox.Button>
                                            </div>
                                            <Transition as={Fragment} leave="transition ease-in duration-100" leaveFrom="opacity-100" leaveTo="opacity-0" afterLeave={() => setQueryClient("")}>
                                                <Combobox.Options className="absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-lg bg-white py-1 text-base shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none sm:text-sm">
                                                    {filteredClients.map((client) => (
                                                        <Combobox.Option key={client.id} value={client} className={({ active }) => `relative cursor-default select-none py-2 pl-10 pr-4 ${active ? "bg-indigo-600 text-white" : "text-gray-900"}`}>
                                                            {({ selected, active }) => (
                                                                <>
                                                                    <span className={`block truncate ${selected ? "font-medium" : "font-normal"}`}>{client.business_name}</span>
                                                                    {selected ? <span className={`absolute inset-y-0 left-0 flex items-center pl-3 ${active ? "text-white" : "text-indigo-600"}`}><Check className="h-5 w-5" aria-hidden="true" /></span> : null}
                                                                </>
                                                            )}
                                                        </Combobox.Option>
                                                    ))}
                                                </Combobox.Options>
                                            </Transition>
                                        </div>
                                    </Combobox>
                                )}
                                {(clientErrors.client_name || errors.client_name) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.client_name || errors.client_name}</span>}
                            </div>

                            <div className="md:col-span-1">
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Consignar a <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="consigned_to"
                                    type="text"
                                    required
                                    value={data.consigned_to}
                                    onChange={(e) => {
                                        setData("consigned_to", e.target.value);
                                        clearClientError("consigned_to");
                                    }}
                                    placeholder="Nombre del consignatario"
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${(clientErrors.consigned_to || errors.consigned_to) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.consigned_to || errors.consigned_to) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.consigned_to || errors.consigned_to}</span>}
                            </div>

                            {/* REMOVED FROM VIEW: RFC and ADDRESS */}

                            {/* SECTION: Datos del Transportista */}
                            <div className="md:col-span-2 mt-4">
                                <h4 className="text-gray-800 font-bold text-lg border-b pb-2 mb-4 flex items-center">
                                    <Truck className="w-5 h-5 mr-2 text-indigo-600" />
                                    Datos del Transportista
                                </h4>
                            </div>

                            <div className="md:col-span-2">
                                <div className="flex justify-between items-center mb-1">
                                    <label className="block text-sm font-bold text-gray-700">
                                        Escanear Operador (QR)
                                    </label>
                                    <button
                                        type="button"
                                        onClick={() => setShowQrScanner(true)}
                                        className="text-xs flex items-center text-indigo-600 hover:text-indigo-800 font-bold bg-indigo-50 px-2 py-1 rounded transition-colors"
                                    >
                                        <Scan className="w-3 h-3 mr-1" />
                                        Usar Cámara
                                    </button>
                                </div>
                                <div className="relative">
                                    <div className="relative">
                                        <input
                                            id="qr-input"
                                            data-qr-input="true"
                                            type="text"
                                            value={qrInput}
                                            onKeyDown={handleQrInputKeyDown}
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                setQrInput(val);
                                                // If operator is selected, clearing it resets the selection
                                                if (data.operator_id && val === "") {
                                                    setData(d => ({
                                                        ...d,
                                                        operator_id: "",
                                                        operator_name: "",
                                                        transport_company: "",
                                                        unit_type: "",
                                                        tractor_plate: "",
                                                        trailer_plate: "",
                                                        economic_number: "",
                                                        unit_number: "",
                                                        license_number: "",
                                                    }));
                                                    setOperatorAssignments([]);
                                                    setSelectedOperator(null);
                                                }
                                            }}
                                            className={`w-full rounded-lg border-2 shadow-sm py-2.5 pl-10 pr-10 outline-none transition-all ${data.operator_id
                                                ? "border-green-500 bg-green-50 text-green-800 font-bold focus:border-green-500 focus:ring-green-200"
                                                : "border-indigo-300 focus:border-indigo-500 focus:ring-4 focus:ring-indigo-200"
                                                }`}
                                            placeholder={data.operator_id ? "Escanee nuevo para cambiar..." : "Escriba nombre o escanee QR..."}
                                            autoComplete="off"
                                            autoFocus={!data.operator_id}
                                        />
                                        <div className="absolute inset-y-0 left-0 flex items-center pl-3">
                                            {data.operator_id ? (
                                                <Check className="w-5 h-5 text-green-600" />
                                            ) : (
                                                <Scan className="w-5 h-5 text-gray-400" />
                                            )}
                                        </div>
                                        {/* Clear Button if operator is selected */}
                                        {data.operator_id && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setData(d => ({
                                                        ...d,
                                                        operator_id: "",
                                                        operator_name: "",
                                                        transport_company: "",
                                                        unit_type: "",
                                                        tractor_plate: "",
                                                        trailer_plate: "",
                                                        economic_number: "",
                                                        unit_number: "",
                                                        license_number: "",
                                                    }));
                                                    setOperatorAssignments([]);
                                                    setQrInput("");
                                                    setTimeout(() => document.querySelector<HTMLInputElement>('input[placeholder="Escanee código QR aquí..."]')?.focus(), 100);
                                                }}
                                                className="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-red-500"
                                            >
                                                <svg xmlns="http://www.w3.org/2000/svg" className="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fillRule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clipRule="evenodd" />
                                                </svg>
                                            </button>
                                        )}
                                    </div>
                                    {!data.operator_id && (
                                        <p className="text-xs text-indigo-500 mt-1 font-medium animate-pulse">
                                            Escanee con lector físico o presione Enter tras escribir.
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="md:col-span-2">
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Nombre del Operador <span className="text-red-500">*</span>
                                </label>
                                <div className="relative">
                                    <input
                                        name="operator_name"
                                        type="text"
                                        required
                                        value={data.operator_name}
                                        readOnly={!!data.operator_id}
                                        onChange={(e) => {
                                            setData("operator_name", e.target.value.toUpperCase());
                                            clearClientError("operator_name");
                                        }}
                                        placeholder="Nombre completo del chofer"
                                        className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 pl-10 uppercase font-bold transition-all ${data.operator_id ? 'bg-gray-100 cursor-not-allowed text-gray-700' : 'bg-white'} ${(clientErrors.operator_name || errors.operator_name) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                    />
                                    <User className="w-5 h-5 text-gray-400 absolute left-3 top-2.5" />
                                </div>
                                {(clientErrors.operator_name || errors.operator_name) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.operator_name || errors.operator_name}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Empresa Transportista <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="transport_company"
                                    type="text"
                                    required
                                    value={data.transport_company}
                                    readOnly={!!data.operator_id}
                                    onChange={(e) => {
                                        setData("transport_company", e.target.value);
                                        clearClientError("transport_company");
                                    }}
                                    placeholder="Nombre de la línea fletera"
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${data.operator_id ? 'bg-gray-100 cursor-not-allowed font-medium' : ''} ${(clientErrors.transport_company || errors.transport_company) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.transport_company || errors.transport_company) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.transport_company || errors.transport_company}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Carta Porte <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="carta_porte"
                                    type="text"
                                    required
                                    value={data.carta_porte}
                                    onChange={(e) => {
                                        setData("carta_porte", e.target.value);
                                        clearClientError("carta_porte");
                                    }}
                                    placeholder="Folio de carta porte"
                                    className={`w-full rounded-lg shadow-sm py-2.5 px-3 ${cartaPorteWarning
                                        ? 'border-yellow-400 focus:border-yellow-500 bg-yellow-50'
                                        : (clientErrors.carta_porte || errors.carta_porte)
                                        ? 'border-red-500 bg-red-50 focus:border-red-500'
                                        : 'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500'
                                        }`}
                                />
                                {(clientErrors.carta_porte || errors.carta_porte) && (
                                    <p className="text-red-500 text-xs mt-1 font-bold">
                                        {clientErrors.carta_porte || errors.carta_porte}
                                    </p>
                                )}
                                {cartaPorteWarning && (
                                    <p className="text-yellow-700 text-xs mt-1 font-bold animate-pulse">
                                        {cartaPorteWarning}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Tipo de Unidad <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="unit_type"
                                    type="text"
                                    required
                                    value={data.unit_type}
                                    readOnly={!!data.operator_id}
                                    onChange={(e) => {
                                        setData("unit_type", e.target.value);
                                        clearClientError("unit_type");
                                    }}
                                    placeholder="TOLVA, VOLTEO, CAJA..."
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${data.operator_id ? 'bg-gray-100 cursor-not-allowed font-medium' : ''} ${(clientErrors.unit_type || errors.unit_type) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.unit_type || errors.unit_type) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.unit_type || errors.unit_type}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Placas Tractor <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="tractor_plate"
                                    type="text"
                                    required
                                    value={data.tractor_plate}
                                    readOnly={!!data.operator_id}
                                    onChange={(e) => {
                                        setData("tractor_plate", e.target.value);
                                        clearClientError("tractor_plate");
                                    }}
                                    placeholder="Placas tractor"
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${data.operator_id ? 'bg-gray-100 cursor-not-allowed font-medium' : ''} ${(clientErrors.tractor_plate || errors.tractor_plate) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.tractor_plate || errors.tractor_plate) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.tractor_plate || errors.tractor_plate}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Placas Remolque <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="trailer_plate"
                                    type="text"
                                    required
                                    value={data.trailer_plate}
                                    readOnly={!!data.operator_id}
                                    onChange={(e) => {
                                        setData("trailer_plate", e.target.value);
                                        clearClientError("trailer_plate");
                                    }}
                                    placeholder="Placas remolque o S/R"
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${data.operator_id ? 'bg-gray-100 cursor-not-allowed font-medium' : ''} ${(clientErrors.trailer_plate || errors.trailer_plate) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.trailer_plate || errors.trailer_plate) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.trailer_plate || errors.trailer_plate}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Económico <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="economic_number"
                                    type="text"
                                    required
                                    value={data.economic_number}
                                    readOnly={!!data.operator_id}
                                    onChange={(e) => {
                                        setData("economic_number", e.target.value);
                                        clearClientError("economic_number");
                                    }}
                                    placeholder="No. Económico"
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${data.operator_id ? 'bg-gray-100 cursor-not-allowed font-medium' : ''} ${(clientErrors.economic_number || errors.economic_number) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.economic_number || errors.economic_number) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.economic_number || errors.economic_number}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Licencia <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="license_number"
                                    type="text"
                                    required
                                    value={data.license_number}
                                    readOnly={!!data.operator_id}
                                    onChange={(e) => {
                                        setData("license_number", e.target.value);
                                        clearClientError("license_number");
                                    }}
                                    placeholder="No. de Licencia"
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${data.operator_id ? 'bg-gray-100 cursor-not-allowed font-medium' : ''} ${(clientErrors.license_number || errors.license_number) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.license_number || errors.license_number) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.license_number || errors.license_number}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Unidad / Marca <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="unit_number"
                                    type="text"
                                    required
                                    value={data.unit_number}
                                    readOnly={!!data.operator_id && !!data.unit_number}
                                    onChange={(e) => {
                                        setData("unit_number", e.target.value);
                                        clearClientError("unit_number");
                                    }}
                                    placeholder="KENWORTH, FREIGHTLINER..."
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${data.operator_id && data.unit_number ? 'bg-gray-100 cursor-not-allowed font-medium' : ''} ${(clientErrors.unit_number || errors.unit_number) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                />
                                {(clientErrors.unit_number || errors.unit_number) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.unit_number || errors.unit_number}</span>}
                            </div>

                            {/* SECTION: Detalle del Embarque */}
                            <div className="md:col-span-2 mt-4">
                                <h4 className="text-gray-800 font-bold text-lg border-b pb-2 mb-4 flex items-center">
                                    <Box className="w-5 h-5 mr-2 text-indigo-600" />
                                    Detalle del Embarque
                                </h4>
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Producto <span className="text-red-500">*</span>
                                </label>
                                {data.sales_order_id ? (
                                    <div className="relative">
                                        <input
                                            name="product"
                                            type="text"
                                            value={data.product}
                                            readOnly
                                            className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 pl-10 bg-gray-100 font-bold text-gray-700 cursor-not-allowed ${(clientErrors.product || errors.product) ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300'}`}
                                        />
                                        <Box className="w-5 h-5 text-gray-400 absolute left-3 top-2.5" />
                                    </div>
                                ) : (
                                    <select
                                        name="product"
                                        value={data.product}
                                        onChange={(e) => {
                                            setData("product", e.target.value);
                                            clearClientError("product");
                                        }}
                                        className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 ${(clientErrors.product || errors.product) ? 'border-red-500 bg-red-50 text-red-900' : 'border-gray-300'}`}
                                    >
                                        <option value="">Seleccione...</option>
                                        {products.map((p) => (
                                            <option key={p.id} value={p.name}>
                                                {p.code} - {p.name}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                {(clientErrors.product || errors.product) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.product || errors.product}</span>}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Saldo OV (TM)
                                </label>
                                <input
                                    type="text"
                                    value={data.balance}
                                    readOnly
                                    className="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 bg-indigo-50 font-black text-indigo-700"
                                />
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Presentación <span className="text-red-500">*</span>
                                </label>
                                {data.sales_order_id ? (
                                    <input
                                        name="presentation"
                                        type="text"
                                        value={data.presentation}
                                        readOnly
                                        className="w-full rounded-lg border-gray-300 shadow-sm py-2.5 px-3 uppercase bg-gray-100 font-bold text-gray-700 cursor-not-allowed"
                                    />
                                ) : (
                                    <select
                                        name="presentation"
                                        value={data.presentation}
                                        onChange={(e) => {
                                            const newPres = e.target.value;
                                            setData((prev) => {
                                                let obs = prev.observations || "";
                                                if (newPres !== "ENVASADO") {
                                                    obs = obs.replace(/\bTIPO DE SACO:\s*[^,\r\n;\.]+/gi, "").trim();
                                                }
                                                return {
                                                    ...prev,
                                                    presentation: newPres,
                                                    sack_type: newPres === "ENVASADO" ? prev.sack_type : "",
                                                    observations: obs,
                                                };
                                            });
                                            clearClientError("presentation");
                                        }}
                                        className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${(clientErrors.presentation || errors.presentation) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                    >
                                        <option value="GRANEL">GRANEL</option>
                                        <option value="ENVASADO">ENVASADO</option>
                                    </select>
                                )}
                                {(clientErrors.presentation || errors.presentation) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.presentation || errors.presentation}</span>}
                            </div>

                            {data.presentation === "ENVASADO" && (
                                <>
                                    <div>
                                        <label className="block text-sm font-bold text-gray-700 mb-1">
                                            Tamaño de Saco <span className="text-red-500">*</span>
                                        </label>
                                        <select
                                            name="sack_type"
                                            value={data.sack_type}
                                            onChange={(e) => {
                                                setData("sack_type", e.target.value);
                                                clearClientError("sack_type");
                                            }}
                                            className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 font-bold text-blue-800 ${(clientErrors.sack_type || errors.sack_type) ? 'border-red-500 bg-red-50' : 'border-gray-300'}`}
                                        >
                                            <option value="">Seleccione...</option>
                                            <option value="25">25 KG</option>
                                            <option value="50">50 KG</option>
                                            <option value="200">200 KG</option>
                                            <option value="500">500 KG</option>
                                            <option value="1000">1000 KG</option>
                                        </select>
                                        {(clientErrors.sack_type || errors.sack_type) && <span className="text-xs text-red-500 mt-1 block font-bold">{clientErrors.sack_type || errors.sack_type}</span>}
                                    </div>

                                    {data.client_name?.toUpperCase().includes("AGROINDUSTRIAS DEL BALSAS") && data.consigned_to?.toUpperCase().includes("SADER") && (
                                        <div>
                                            <label className="block text-sm font-bold text-gray-700 mb-1">
                                                QR Fertinal (Opcional)
                                            </label>
                                            <div className="relative">
                                                <input
                                                    type="text"
                                                    value={data.qr_fertinal}
                                                    onChange={(e) => setData("qr_fertinal", e.target.value)}
                                                    placeholder="Folio QR Fertinal..."
                                                    className="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 pl-10 uppercase font-bold text-green-700 placeholder:text-gray-300"
                                                />
                                                <Scan className="w-5 h-5 text-green-500 absolute left-3 top-2.5" />
                                            </div>
                                            <p className="text-[10px] text-gray-400 mt-1 italic">
                                                * Campo específico para Fertinal (Envasado) consignado a SADER
                                            </p>
                                        </div>
                                    )}
                                </>
                            )}

                            <div>
                                <OriginDropdown
                                    value={data.origin_id}
                                    initialOrigins={origins}
                                    onChange={(id) => {
                                        setData("origin_id", id);
                                        const found = origins.find((o) => String(o.id) === String(id));
                                        setSelectedOriginName(found?.name || "");
                                        clearClientError("origin_id");
                                    }}
                                    onSelect={(origin) => {
                                        setSelectedOriginName(origin?.name || "");
                                    }}
                                    error={clientErrors.origin_id || errors.origin_id}
                                />
                                {(clientErrors.origin_id || errors.origin_id) && (
                                    <span className="text-xs text-red-500 mt-1 block font-bold">
                                        {clientErrors.origin_id || errors.origin_id}
                                    </span>
                                )}
                                {showCancelOnCreateCheckbox && (
                                    <label className="mt-2.5 flex items-center gap-2.5 p-2.5 rounded-lg border border-red-200 bg-red-50/70 cursor-pointer select-none hover:bg-red-50 transition">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(data.cancel_after_create)}
                                            onChange={(e) => setData("cancel_after_create", e.target.checked)}
                                            className="h-4 w-4 rounded border-red-300 text-red-600 focus:ring-red-500 cursor-pointer"
                                        />
                                        <span className="text-xs font-bold uppercase tracking-wide text-red-800">
                                            CANCELAR ORDEN DE EMBARQUE
                                        </span>
                                    </label>
                                )}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Ton. Programadas <span className="text-red-500">*</span>
                                </label>
                                <input
                                    name="programmed_tons"
                                    type="number"
                                    step="0.01"
                                    required
                                    min="0.01"
                                    value={data.programmed_tons}
                                    onWheel={(e) => e.currentTarget.blur()}
                                    onChange={(e) => {
                                        setData("programmed_tons", e.target.value);
                                        clearClientError("programmed_tons");
                                    }}
                                    className={`w-full rounded-lg shadow-sm focus:ring-indigo-500 py-2.5 px-3 font-bold ${
                                        (clientErrors.programmed_tons || errors.programmed_tons || (data.programmed_tons !== "" && Number(data.programmed_tons) <= 0))
                                            ? 'border-red-500 focus:border-red-500 bg-red-50'
                                            : Number(data.programmed_tons) > Number(data.balance)
                                            ? 'border-amber-400 focus:border-amber-500 bg-amber-50/40 text-amber-900'
                                            : 'border-gray-300 focus:border-indigo-500'
                                    }`}
                                    placeholder="0.00"
                                />
                                {Number(data.programmed_tons) > Number(data.balance) && (
                                    <p className="text-amber-700 text-[11px] mt-1 font-semibold flex items-center gap-1">
                                        <span>⚠️</span>
                                        <span>Excede el saldo de la OV ({data.balance} TM) — Se permitirá guardar para ajuste de peso posterior.</span>
                                    </p>
                                )}
                                {(clientErrors.programmed_tons || errors.programmed_tons) && (
                                    <p className="text-red-500 text-xs mt-1 font-bold">{clientErrors.programmed_tons || errors.programmed_tons}</p>
                                )}
                                {data.programmed_tons !== "" && Number(data.programmed_tons) <= 0 && (
                                    <p className="text-red-600 text-[10px] mt-1 font-bold">
                                        ❌ El tonelaje debe ser mayor a 0
                                    </p>
                                )}
                            </div>

                            <div>
                                <DestinationDropdown
                                    value={data.destination_id}
                                    initialDestinations={destinations}
                                    onChange={(id) => {
                                        const match = destinations?.find((d: any) => d.id === id);
                                        setData((prev) => ({
                                            ...prev,
                                            destination_id: id,
                                            destination: match ? match.name : prev.destination,
                                        }));
                                        clearClientError("destination_id");
                                    }}
                                    error={clientErrors.destination_id || errors.destination_id}
                                />
                                {(clientErrors.destination_id || errors.destination_id) && (
                                    <span className="text-xs text-red-500 mt-1 block font-bold">
                                        {clientErrors.destination_id || errors.destination_id}
                                    </span>
                                )}
                            </div>

                            <div>
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Estado <span className="text-red-500">*</span>
                                </label>
                                <select
                                    name="state"
                                    value={data.state}
                                    onChange={(e) => {
                                        setData("state", e.target.value);
                                        clearClientError("state");
                                    }}
                                    className={`w-full rounded-lg shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5 px-3 uppercase ${(clientErrors.state || errors.state) ? 'border-red-500 bg-red-50 text-red-900 ring-1 ring-red-500' : 'border-gray-300'}`}
                                >
                                    <option value="">Seleccione...</option>
                                    <option value="AGUASCALIENTES">AGUASCALIENTES</option>
                                    <option value="BAJA CALIFORNIA">BAJA CALIFORNIA</option>
                                    <option value="BAJA CALIFORNIA SUR">BAJA CALIFORNIA SUR</option>
                                    <option value="CAMPECHE">CAMPECHE</option>
                                    <option value="CHIAPAS">CHIAPAS</option>
                                    <option value="CHIHUAHUA">CHIHUAHUA</option>
                                    <option value="CIUDAD DE MEXICO">CIUDAD DE MÉXICO</option>
                                    <option value="COAHUILA">COAHUILA</option>
                                    <option value="COLIMA">COLIMA</option>
                                    <option value="DURANGO">DURANGO</option>
                                    <option value="ESTADO DE MEXICO">ESTADO DE MÉXICO</option>
                                    <option value="GUANAJUATO">GUANAJUATO</option>
                                    <option value="GUERRERO">GUERRERO</option>
                                    <option value="HIDALGO">HIDALGO</option>
                                    <option value="JALISCO">JALISCO</option>
                                    <option value="MICHOACAN">MICHOACÁN</option>
                                    <option value="MORELOS">MORELOS</option>
                                    <option value="NAYARIT">NAYARIT</option>
                                    <option value="NUEVO LEON">NUEVO LEÓN</option>
                                    <option value="OAXACA">OAXACA</option>
                                    <option value="PUEBLA">PUEBLA</option>
                                    <option value="QUERETARO">QUERÉTARO</option>
                                    <option value="QUINTANA ROO">QUINTANA ROO</option>
                                    <option value="SAN LUIS POTOSI">SAN LUIS POTOSÍ</option>
                                    <option value="SINALOA">SINALOA</option>
                                    <option value="SONORA">SONORA</option>
                                    <option value="TABASCO">TABASCO</option>
                                    <option value="TAMAULIPAS">TAMAULIPAS</option>
                                    <option value="TLAXCALA">TLAXCALA</option>
                                    <option value="VERACRUZ">VERACRUZ</option>
                                    <option value="YUCATAN">YUCATÁN</option>
                                    <option value="ZACATECAS">ZACATECAS</option>
                                </select>
                                {(clientErrors.state || errors.state) && (
                                    <span className="text-xs text-red-500 mt-1 block font-bold">
                                        {clientErrors.state || errors.state}
                                    </span>
                                )}
                            </div>

                            {/* SECTION: Observaciones */}
                            <div className="md:col-span-2">
                                <label className="block text-sm font-bold text-gray-700 mb-1">
                                    Observaciones
                                </label>
                                <textarea
                                    rows={3}
                                    value={data.observations}
                                    onChange={(e) => setData("observations", e.target.value)}
                                    className="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 p-3"
                                    placeholder="Comentarios adicionales..."
                                ></textarea>
                            </div>
                        </div>

                        <div className="mt-10 pt-6 border-t border-gray-100 flex flex-col md:flex-row justify-between items-center gap-6">
                            <div className="flex flex-col sm:flex-row items-center gap-4 w-full md:w-auto">
                                <div className="text-gray-500 text-sm italic whitespace-nowrap">
                                    Documentador: <span className="font-bold text-indigo-600">{data.documenter_name}</span>
                                </div>
                                <div className="flex flex-col">
                                    <div className={`flex items-center gap-3 px-3 py-1.5 rounded-lg border transition-all ${
                                        (clientErrors.scale_operator_id || errors.scale_operator_id)
                                            ? 'bg-red-50 border-red-500 ring-2 ring-red-500'
                                            : 'bg-indigo-50/50 border-indigo-100'
                                    } w-full sm:w-auto`}>
                                        <label className="text-gray-700 text-xs font-bold uppercase tracking-wider whitespace-nowrap flex items-center gap-1">
                                            BÁSCULA: <span className="text-red-500">*</span>
                                        </label>
                                        <select
                                            name="scale_operator_id"
                                            value={data.scale_operator_id}
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                const selectedOp = scale_operators?.find((op: { id: number; name: string }) => op.id.toString() === val);
                                                setData((prev) => ({
                                                    ...prev,
                                                    scale_operator_id: val,
                                                    scale_name: selectedOp ? selectedOp.name : "",
                                                }));
                                                clearClientError("scale_operator_id");
                                            }}
                                            className="text-xs p-1.5 border-none bg-transparent focus:ring-0 font-bold text-indigo-700 cursor-pointer min-w-[150px] flex-1"
                                        >
                                            <option value="">-- SELECCIONAR --</option>
                                            {scale_operators?.map((op: { id: number; name: string }) => (
                                                <option key={op.id} value={op.id}>{op.name.toUpperCase()}</option>
                                            ))}
                                        </select>
                                    </div>
                                    {(clientErrors.scale_operator_id || errors.scale_operator_id) && (
                                        <span className="text-xs text-red-500 mt-1 font-bold">
                                            {clientErrors.scale_operator_id || errors.scale_operator_id}
                                        </span>
                                    )}
                                </div>
                            </div>
                            <div className="w-full md:w-auto flex justify-end">
                                <button
                                    type="submit"
                                    onClick={runSubmit}
                                    disabled={processing}
                                    className="w-full md:w-auto inline-flex items-center justify-center px-8 py-3.5 border border-transparent text-sm font-bold rounded-md shadow-lg text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-4 focus:ring-green-200 transition-all transform hover:-translate-y-0.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    <Save className="w-5 h-5 mr-2" />
                                    {processing ? "Guardando..." : "GUARDAR ORDEN DE EMBARQUE"}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div >

            <QrScannerModal
                isOpen={showQrScanner}
                onClose={() => setShowQrScanner(false)}
                onScan={handleQrScan}
                title="Escanear Operador"
            />
        </DashboardLayout >
    );
}
