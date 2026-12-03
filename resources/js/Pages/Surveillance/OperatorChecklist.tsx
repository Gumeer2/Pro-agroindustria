import React, { useState, useRef, useEffect } from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, Link, router, useForm } from "@inertiajs/react";
import axios from "axios";
import Swal from "sweetalert2";
import {
    ArrowLeft,
    Camera,
    CheckCircle2,
    Clock,
    ClipboardCheck,
    FileCheck2,
    Loader2,
    QrCode,
    RefreshCw,
    ShieldAlert,
    Trash2,
    Truck,
    UserCheck,
    UserPlus,
    X,
} from "lucide-react";

interface ClientItem {
    id: number;
    business_name: string;
}

interface OrderMatch {
    id: string;
    folio: string;
    operator_name: string;
    tractor_plate: string;
    client_name: string;
    status: string;
}

interface DocumentationCheck {
    documented: boolean;
    match_type: string | null;
    similarity: number | null;
    order: OrderMatch | null;
    warning: string | null;
}

interface ChecklistItem {
    id: number;
    operator_name: string;
    economic_number: string | null;
    transport_line: string;
    client_id: number | null;
    client_name: string;
    tractor_plate: string;
    tractor_plate_photo_url: string | null;
    trailer_plate_1: string;
    trailer_plate_1_photo_url: string | null;
    is_full: boolean;
    trailer_plate_2: string | null;
    trailer_plate_2_photo_url: string | null;
    inspection_date: string;
    inspection_time: string;
    documentation_check: DocumentationCheck;
}

declare global {
    interface Window {
        Tesseract?: any;
    }
}

function getNowDate(): string {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function getNowTime(): string {
    const now = new Date();
    const hh = String(now.getHours()).padStart(2, "0");
    const mm = String(now.getMinutes()).padStart(2, "0");
    return `${hh}:${mm}`;
}

async function loadTesseract(): Promise<any> {
    if (window.Tesseract) return window.Tesseract;

    await new Promise<void>((resolve, reject) => {
        const existing = document.querySelector('script[data-tesseract="true"]');
        if (existing) {
            existing.addEventListener("load", () => resolve());
            existing.addEventListener("error", () => reject(new Error("No se pudo cargar OCR")));
            return;
        }
        const script = document.createElement("script");
        script.src = "https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js";
        script.async = true;
        script.dataset.tesseract = "true";
        script.onload = () => resolve();
        script.onerror = () => reject(new Error("No se pudo cargar el lector OCR desde CDN"));
        document.head.appendChild(script);
    });

    return window.Tesseract;
}

function computeOtsuThreshold(grayValues: Uint8ClampedArray): number {
    const hist = new Int32Array(256);
    for (let i = 0; i < grayValues.length; i++) {
        hist[grayValues[i]]++;
    }
    const total = grayValues.length;
    let sum = 0;
    for (let t = 0; t < 256; t++) sum += t * hist[t];

    let sumB = 0;
    let wB = 0;
    let maxVar = 0;
    let threshold = 135;

    for (let t = 0; t < 256; t++) {
        wB += hist[t];
        if (wB === 0) continue;
        const wF = total - wB;
        if (wF === 0) break;
        sumB += t * hist[t];
        const mB = sumB / wB;
        const mF = (sum - sumB) / wF;
        const betweenVar = wB * wF * (mB - mF) * (mB - mF);
        if (betweenVar > maxVar) {
            maxVar = betweenVar;
            threshold = t;
        }
    }
    return threshold;
}

async function preprocessImageForPlateOcr(
    file: File
): Promise<{ soft: string; binary: string }> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => {
            const img = new Image();
            img.onload = () => {
                const maxWidth = 1200;
                const scale = img.width > maxWidth ? maxWidth / img.width : 1;
                const rawW = Math.round(img.width * scale);
                const rawH = Math.round(img.height * scale);

                // Step 1: Draw scaled image to detect ROI (area of interest with highest horizontal edge density)
                const srcCanvas = document.createElement("canvas");
                srcCanvas.width = rawW;
                srcCanvas.height = rawH;
                const srcCtx = srcCanvas.getContext("2d");
                if (!srcCtx) {
                    const fallback = reader.result as string;
                    resolve({ soft: fallback, binary: fallback });
                    return;
                }
                srcCtx.drawImage(img, 0, 0, rawW, rawH);
                const srcData = srcCtx.getImageData(0, 0, rawW, rawH).data;

                const rowEnergy = new Float32Array(rawH);
                const lum = new Uint8ClampedArray(rawW * rawH);
                for (let y = 0; y < rawH; y++) {
                    let energy = 0;
                    for (let x = 0; x < rawW; x++) {
                        const idx = (y * rawW + x) * 4;
                        const g = Math.round(
                            0.299 * srcData[idx] + 0.587 * srcData[idx + 1] + 0.114 * srcData[idx + 2]
                        );
                        lum[y * rawW + x] = g;
                        if (x > 0) {
                            energy += Math.abs(g - lum[y * rawW + x - 1]);
                        }
                    }
                    rowEnergy[y] = energy / Math.max(1, rawW);
                }

                // Auto-crop vertical band of interest only when image has tall uncropped margins
                let roiY = 0;
                let roiH = rawH;
                if (rawH > 60 && rawH / Math.max(1, rawW) > 0.65) {
                    let maxEnergy = 0;
                    for (let y = 0; y < rawH; y++) {
                        if (rowEnergy[y] > maxEnergy) maxEnergy = rowEnergy[y];
                    }
                    const cutoff = maxEnergy * 0.28;
                    let topY = 0;
                    let botY = rawH - 1;
                    while (topY < rawH - 1 && rowEnergy[topY] < cutoff) topY++;
                    while (botY > topY && rowEnergy[botY] < cutoff) botY--;

                    const padY = Math.round((botY - topY) * 0.12);
                    const candY = Math.max(0, topY - padY);
                    const candH = Math.min(rawH - candY, botY - topY + padY * 2);
                    if (candH >= Math.max(30, rawH * 0.25)) {
                        roiY = candY;
                        roiH = candH;
                    }
                }

                const roiX = 0;
                const roiW = rawW;

                // Step 2: Contrast stretching (2nd-98th percentile) to handle low light & glare
                const hist = new Int32Array(256);
                let pixelCount = 0;
                for (let y = roiY; y < roiY + roiH; y++) {
                    for (let x = roiX; x < roiX + roiW; x++) {
                        hist[lum[y * rawW + x]]++;
                        pixelCount++;
                    }
                }
                let minLum = 0;
                let maxLum = 255;
                let acc = 0;
                for (let i = 0; i < 256; i++) {
                    acc += hist[i];
                    if (acc >= pixelCount * 0.02) {
                        minLum = i;
                        break;
                    }
                }
                acc = 0;
                for (let i = 255; i >= 0; i--) {
                    acc += hist[i];
                    if (acc >= pixelCount * 0.02) {
                        maxLum = i;
                        break;
                    }
                }
                const lumRange = Math.max(20, maxLum - minLum);

                const stretched = new Uint8ClampedArray(roiW * roiH);
                for (let y = 0; y < roiH; y++) {
                    for (let x = 0; x < roiW; x++) {
                        const rawVal = lum[(roiY + y) * rawW + (roiX + x)];
                        const norm = ((rawVal - minLum) / lumRange) * 255;
                        // Mild contrast boost around midpoint
                        const boosted = Math.min(255, Math.max(0, (norm - 128) * 1.2 + 128));
                        stretched[y * roiW + x] = Math.round(boosted);
                    }
                }

                // Step 3: Gentle 3x3 Sharpen convolution (25% blend) so edges crisp without amplifying scratches
                const sharpened = new Uint8ClampedArray(roiW * roiH);
                for (let y = 0; y < roiH; y++) {
                    for (let x = 0; x < roiW; x++) {
                        const idx = y * roiW + x;
                        if (x === 0 || y === 0 || x === roiW - 1 || y === roiH - 1) {
                            sharpened[idx] = stretched[idx];
                            continue;
                        }
                        const center = stretched[idx];
                        const lap =
                            5 * center -
                            stretched[idx - 1] -
                            stretched[idx + 1] -
                            stretched[idx - roiW] -
                            stretched[idx + roiW];
                        const blended = center * 0.75 + lap * 0.25;
                        sharpened[idx] = Math.min(255, Math.max(0, Math.round(blended)));
                    }
                }

                const otsu = computeOtsuThreshold(sharpened);
                const pad = 30;

                const makeCanvas = (mode: "soft" | "binary") => {
                    const canvas = document.createElement("canvas");
                    canvas.width = roiW + pad * 2;
                    canvas.height = roiH + pad * 2;
                    const ctx = canvas.getContext("2d");
                    if (!ctx) return reader.result as string;

                    ctx.fillStyle = "#FFFFFF";
                    ctx.fillRect(0, 0, canvas.width, canvas.height);

                    const outImg = ctx.createImageData(roiW, roiH);
                    const outData = outImg.data;
                    for (let i = 0; i < sharpened.length; i++) {
                        const val =
                            mode === "binary" ? (sharpened[i] < otsu ? 0 : 255) : sharpened[i];
                        const p = i * 4;
                        outData[p] = val;
                        outData[p + 1] = val;
                        outData[p + 2] = val;
                        outData[p + 3] = 255;
                    }
                    ctx.putImageData(outImg, pad, pad);
                    return canvas.toDataURL("image/png");
                };

                resolve({
                    soft: makeCanvas("soft"),
                    binary: makeCanvas("binary"),
                });
            };
            img.onerror = () => reject(new Error("Error al procesar la imagen"));
            img.src = reader.result as string;
        };
        reader.onerror = () => reject(new Error("Error al leer el archivo"));
        reader.readAsDataURL(file);
    });
}

function toSctLetter(ch: string): string {
    const map: Record<string, string> = {
        "0": "D",
        "8": "B",
        "1": "L",
        "5": "S",
        "2": "Z",
        "6": "G",
        "4": "A",
        I: "L",
        O: "D",
        Q: "G",
    };
    return map[ch] || ch;
}

function toSctDigit(ch: string): string {
    const map: Record<string, string> = {
        O: "0",
        D: "0",
        Q: "0",
        U: "0",
        B: "8",
        Z: "2",
        S: "5",
        G: "6",
        I: "1",
        L: "1",
        A: "4",
        T: "7",
    };
    return map[ch] || ch;
}

function applyMexicanPlateRules(plate: string): string {
    const parts = plate.split("-").filter(Boolean);
    if (parts.length !== 3) {
        return plate;
    }

    let [p1, p2, p3] = parts;

    // Trim stray border character if OCR added 1 extra char to a 2-4-1 truck plate
    if (p1.length === 3 && p2.length === 4 && p3.length === 1) {
        p1 = p1.slice(1);
    }

    const isAuto = p1.length === 3 && p2.length === 3 && p3.length === 1; // LLL-NNN-L
    const isTruck = p1.length === 2 && p2.length === 4 && p3.length === 1; // LL-NNNN-L
    const isMoto = (p1.length === 1 || p1.length === 2) && p2.length === 3 && p3.length === 1; // L-NNN-L / LL-NNN-L

    if (isAuto || isTruck || isMoto) {
        p1 = p1.split("").map(toSctLetter).join("");
        p2 = p2.split("").map(toSctDigit).join("");
        p3 = p3.split("").map(toSctLetter).join("");
        return `${p1}-${p2}-${p3}`;
    }

    return plate;
}

function extractPlateText(rawText: string): string {
    const normalized = rawText
        .toUpperCase()
        .replace(/[—–]/g, "-")
        .replace(/\s*-\s*/g, "-")
        .replace(/[^A-Z0-9\-\s]/g, " ");

    // 1. Prioritize hyphenated or space-separated plate patterns (e.g. XK-8230-B or XK 8230 B)
    const sepMatches = normalized.match(/[A-Z0-9]{1,5}(?:[\s-]+[A-Z0-9]{1,5}){1,2}/g) || [];
    const validSepMatches = sepMatches
        .map((m) => m.trim().replace(/\s+/g, "-").replace(/^-+|-+$/g, ""))
        .filter((m) => {
            const noHyphens = m.replace(/-/g, "");
            return (
                noHyphens.length >= 4 &&
                noHyphens.length <= 9 &&
                /[A-Z]/.test(noHyphens) &&
                /[0-9]/.test(noHyphens)
            );
        })
        .sort((a, b) => {
            const hyphensA = (a.match(/-/g) || []).length;
            const hyphensB = (b.match(/-/g) || []).length;
            if (hyphensB !== hyphensA) return hyphensB - hyphensA;
            return b.length - a.length;
        });

    if (validSepMatches.length > 0) {
        return applyMexicanPlateRules(validSepMatches[0]);
    }

    // 2. Fallback if OCR missed all hyphens/spaces
    const cleaned = normalized
        .split(/\s+/)
        .map((t) => t.replace(/^-+|-+$/g, ""))
        .filter((t) => t.length >= 5 && t.length <= 9 && /[A-Z]/.test(t) && /[0-9]/.test(t));

    if (cleaned.length > 0) {
        return cleaned[0];
    }

    const compact = normalized.replace(/[^A-Z0-9]/g, "");
    if (compact.length >= 5 && compact.length <= 8 && /[A-Z]/.test(compact) && /[0-9]/.test(compact)) {
        return compact;
    }

    return "";
}

export default function OperatorChecklist({
    auth,
    checklists = [],
    clients = [],
}: {
    auth: any;
    checklists: ChecklistItem[];
    clients: ClientItem[];
}) {
    const { data, setData, post, processing, errors, reset } = useForm<{
        operator_name: string;
        economic_number: string;
        transport_line: string;
        client_id: string;
        client_name: string;
        tractor_plate: string;
        tractor_plate_photo: File | null;
        trailer_plate_1: string;
        trailer_plate_1_photo: File | null;
        is_full: boolean;
        trailer_plate_2: string;
        trailer_plate_2_photo: File | null;
        inspection_date: string;
        inspection_time: string;
    }>({
        operator_name: "",
        economic_number: "",
        transport_line: "",
        client_id: "",
        client_name: "",
        tractor_plate: "",
        tractor_plate_photo: null,
        trailer_plate_1: "",
        trailer_plate_1_photo: null,
        is_full: false,
        trailer_plate_2: "",
        trailer_plate_2_photo: null,
        inspection_date: getNowDate(),
        inspection_time: getNowTime(),
    });

    const [previews, setPreviews] = useState<{
        tractor?: string;
        trailer1?: string;
        trailer2?: string;
    }>({});
    const [ocrLoadingField, setOcrLoadingField] = useState<string | null>(null);
    const [verifyingId, setVerifyingId] = useState<number | null>(null);
    const [promotingId, setPromotingId] = useState<number | null>(null);
    const [qrModalItem, setQrModalItem] = useState<ChecklistItem | null>(null);
    const [qrInput, setQrInput] = useState("");
    const [qrChecking, setQrChecking] = useState(false);

    const [cameraField, setCameraField] = useState<"tractor" | "trailer1" | "trailer2" | null>(null);
    const [cameraError, setCameraError] = useState<string | null>(null);
    const videoRef = useRef<HTMLVideoElement>(null);
    const guideRef = useRef<HTMLDivElement>(null);
    const streamRef = useRef<MediaStream | null>(null);

    const tractorInputRef = useRef<HTMLInputElement>(null);
    const trailer1InputRef = useRef<HTMLInputElement>(null);
    const trailer2InputRef = useRef<HTMLInputElement>(null);

    const stopCameraStream = () => {
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }
    };

    const closeCamera = () => {
        stopCameraStream();
        setCameraField(null);
        setCameraError(null);
    };

    const openCamera = async (field: "tractor" | "trailer1" | "trailer2") => {
        setCameraError(null);
        setCameraField(field);

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setCameraError("Tu navegador no permite abrir la cámara directamente en esta URL. Puedes subir una foto manualmente.");
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: "environment" }, width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false,
            });
            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
            }
        } catch {
            setCameraError("No se pudo acceder a la cámara. Verifica los permisos del navegador o sube una foto manualmente.");
        }
    };

    useEffect(() => {
        if (checklists.length === 0) return;
        const interval = setInterval(() => {
            router.reload({ only: ["checklists"] });
        }, 15000);
        return () => clearInterval(interval);
    }, [checklists.length]);

    useEffect(() => {
        return () => stopCameraStream();
    }, []);

    const captureFromCamera = () => {
        if (!videoRef.current || !cameraField) return;
        const video = videoRef.current;
        const vw = video.videoWidth || 1280;
        const vh = video.videoHeight || 720;

        let sx = 0;
        let sy = 0;
        let sw = vw;
        let sh = vh;

        if (guideRef.current) {
            const videoRect = video.getBoundingClientRect();
            const guideRect = guideRef.current.getBoundingClientRect();
            if (videoRect.width > 0 && videoRect.height > 0) {
                const scale = Math.max(videoRect.width / vw, videoRect.height / vh);
                const renderedW = vw * scale;
                const renderedH = vh * scale;
                const offsetX = (renderedW - videoRect.width) / 2;
                const offsetY = (renderedH - videoRect.height) / 2;

                sx = Math.max(0, Math.round(((guideRect.left - videoRect.left) + offsetX) / scale));
                sy = Math.max(0, Math.round(((guideRect.top - videoRect.top) + offsetY) / scale));
                sw = Math.min(vw - sx, Math.round(guideRect.width / scale));
                sh = Math.min(vh - sy, Math.round(guideRect.height / scale));
            }
        }

        const canvas = document.createElement("canvas");
        canvas.width = Math.max(1, sw);
        canvas.height = Math.max(1, sh);
        const ctx = canvas.getContext("2d");
        if (!ctx) return;

        ctx.drawImage(video, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
        const targetField = cameraField;

        canvas.toBlob(
            (blob) => {
                if (!blob) return;
                const file = new File([blob], `placa-${targetField}-${Date.now()}.jpg`, {
                    type: "image/jpeg",
                });
                closeCamera();
                handlePlatePhoto(targetField, file);
            },
            "image/jpeg",
            0.92
        );
    };

    const handlePlatePhoto = async (
        field: "tractor" | "trailer1" | "trailer2",
        file: File | null
    ) => {
        if (!file) return;

        const previewUrl = URL.createObjectURL(file);
        setPreviews((prev) => ({ ...prev, [field]: previewUrl }));

        if (field === "tractor") setData("tractor_plate_photo", file);
        if (field === "trailer1") setData("trailer_plate_1_photo", file);
        if (field === "trailer2") setData("trailer_plate_2_photo", file);

        setOcrLoadingField(field);
        try {
            const Tesseract = await loadTesseract();
            const { soft, binary } = await preprocessImageForPlateOcr(file);
            const worker = await Tesseract.createWorker("eng");
            let detected = "";
            try {
                // Pass 1: Soft grayscale (preserves worn/scratched metal letters like XK-8230-B)
                await worker.setParameters({
                    tessedit_char_whitelist: "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-",
                    tessedit_pageseg_mode: "7",
                });
                const resSoft = await worker.recognize(soft);
                const softCandidate = extractPlateText(resSoft?.data?.text || "");
                const softConf = resSoft?.data?.confidence ?? 0;
                detected = softCandidate;

                // Pass 2: Binary threshold if Pass 1 didn't find a hyphenated plate or has low confidence
                if (!softCandidate || !softCandidate.includes("-") || softConf < 80) {
                    const resBinLine = await worker.recognize(binary);
                    const binCandidate = extractPlateText(resBinLine?.data?.text || "");
                    const binConf = resBinLine?.data?.confidence ?? 0;
                    if (
                        binCandidate &&
                        binCandidate.includes("-") &&
                        (!softCandidate || !softCandidate.includes("-") || binConf > softConf)
                    ) {
                        detected = binCandidate;
                    }
                }

                // Pass 3: Sparse/Block fallback if still nothing
                if (!detected) {
                    await worker.setParameters({
                        tessedit_char_whitelist: "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-",
                        tessedit_pageseg_mode: "6",
                    });
                    const resBlock = await worker.recognize(soft);
                    detected = extractPlateText(resBlock?.data?.text || "");
                }
            } finally {
                await worker.terminate();
            }
            if (detected) {
                if (field === "tractor") setData("tractor_plate", detected);
                if (field === "trailer1") setData("trailer_plate_1", detected);
                if (field === "trailer2") setData("trailer_plate_2", detected);

                Swal.fire({
                    toast: true,
                    position: "top-end",
                    icon: "success",
                    title: `Placa detectada: ${detected}`,
                    showConfirmButton: false,
                    timer: 2500,
                });
            }
        } catch {
            // Silently ignore OCR errors; user can retake photo
        } finally {
            setOcrLoadingField(null);
        }
    };

    const handleClientChange = (val: string) => {
        setData("client_name", val);
        const found = clients.find(
            (c) => c.business_name.toUpperCase() === val.trim().toUpperCase()
        );
        setData("client_id", found ? String(found.id) : "");
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route("surveillance.pre-checklist.store"), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setData((prev) => ({
                    ...prev,
                    operator_name: "",
                    economic_number: "",
                    transport_line: "",
                    client_id: "",
                    client_name: "",
                    tractor_plate: "",
                    tractor_plate_photo: null,
                    trailer_plate_1: "",
                    trailer_plate_1_photo: null,
                    is_full: false,
                    trailer_plate_2: "",
                    trailer_plate_2_photo: null,
                    inspection_date: getNowDate(),
                    inspection_time: getNowTime(),
                }));
                setPreviews({});
                Swal.fire({
                    icon: "success",
                    title: "Registrado en Checklist",
                    text: "El operador quedó registrado en la lista previa de vigilancia.",
                    timer: 2000,
                    showConfirmButton: false,
                });
            },
        });
    };

    const handleVerifyDocumentation = async (item: ChecklistItem, qrCode?: string) => {
        setVerifyingId(item.id);
        try {
            const res = await axios.post(
                route("surveillance.pre-checklist.verify", item.id),
                qrCode ? { qr_code: qrCode } : {}
            );
            const doc: DocumentationCheck = res.data.documentation_check;
            const similar = res.data.similar_official_operator;

            if (doc.documented && doc.order) {
                let extraHtml = "";
                if (doc.warning) {
                    extraHtml += `<p class="mt-2 text-xs text-amber-700 bg-amber-50 p-2 rounded-lg">${doc.warning}</p>`;
                }
                if (similar) {
                    extraHtml += `<p class="mt-2 text-xs text-indigo-700 bg-indigo-50 p-2 rounded-lg">Nota: Ya existe un operador similar en la lista oficial (<strong>${similar.name}</strong> - ${similar.status === "vetoed" ? "VETADO" : "ACTIVO"}).</p>`;
                }

                await Swal.fire({
                    icon: "success",
                    title: "Documentado (QR Listo)",
                    html: `
                        <div class="text-sm text-left space-y-1">
                            <p><strong>Folio Orden:</strong> ${doc.order.folio}</p>
                            <p><strong>Operador en Orden:</strong> ${doc.order.operator_name}</p>
                            <p><strong>Tracto:</strong> ${doc.order.tractor_plate}</p>
                            <p><strong>Cliente:</strong> ${doc.order.client_name || "-"}</p>
                            ${doc.similarity !== null ? `<p><strong>Similitud Nombre:</strong> ${doc.similarity}%</p>` : ""}
                            ${extraHtml}
                        </div>
                    `,
                });
                router.reload({ only: ["checklists"] });
            } else {
                await Swal.fire({
                    icon: "warning",
                    title: "Pendiente de QR / Sin documentar",
                    text:
                        doc.warning ||
                        "No se encontró ninguna orden activa reciente que coincida con el operador y las placas del tracto.",
                });
            }
        } catch (err: any) {
            Swal.fire({
                icon: "error",
                title: "Error al verificar",
                text: err?.response?.data?.message || "No se pudo consultar la documentación.",
            });
        } finally {
            setVerifyingId(null);
        }
    };

    const handlePromote = async (item: ChecklistItem, qrCode?: string) => {
        setPromotingId(item.id);
        try {
            const res = await axios.post(
                route("surveillance.pre-checklist.promote", item.id),
                qrCode ? { qr_code: qrCode } : {}
            );
            await Swal.fire({
                icon: "success",
                title: "Alta Oficial Completada",
                text: res.data.message,
                timer: 2400,
                showConfirmButton: false,
            });
            router.reload({ only: ["checklists"] });
        } catch (err: any) {
            const status = err?.response?.status;
            const payload = err?.response?.data;

            if (status === 409 && payload?.requires_confirmation && payload?.similar_operator) {
                const sim = payload.similar_operator;
                const isVetoed = sim.status === "vetoed";

                const result = await Swal.fire({
                    icon: isVetoed ? "error" : "warning",
                    title: isVetoed ? "Operador Similar VETADO" : "Operador Similar Existente",
                    html: `
                        <div class="text-sm text-left space-y-2">
                            <p>Se encontró un operador muy similar (<strong>${sim.similarity}%</strong>) en la lista oficial:</p>
                            <div class="p-3 rounded-xl bg-slate-100 border">
                                <p><strong>Nombre:</strong> ${sim.name}</p>
                                <p><strong>Estatus:</strong> <span class="${isVetoed ? "text-red-600 font-bold" : "text-emerald-700 font-bold"}">${isVetoed ? "VETADO" : "ACTIVO"}</span></p>
                                <p><strong>Tracto:</strong> ${sim.tractor_plate || "-"}</p>
                                ${isVetoed && sim.veto_reason ? `<p class="text-red-600"><strong>Motivo veto:</strong> ${sim.veto_reason}</p>` : ""}
                            </div>
                            <p class="text-xs text-slate-500">¿Es la misma persona? Si lo vinculas, no se duplicará en la lista oficial y se eliminará del checklist.</p>
                        </div>
                    `,
                    showDenyButton: !isVetoed,
                    showCancelButton: true,
                    confirmButtonText: isVetoed ? "Entendido (Bloquear)" : "Sí, vincular al existente",
                    denyButtonText: "No, dar de alta como nuevo",
                    cancelButtonText: "Cancelar",
                });

                if (result.isConfirmed && !isVetoed) {
                    const linkRes = await axios.post(
                        route("surveillance.pre-checklist.promote", item.id),
                        { link_operator_id: sim.id, qr_code: qrCode }
                    );
                    await Swal.fire({
                        icon: "success",
                        title: "Vinculado y Depurado",
                        text: linkRes.data.message,
                        timer: 2200,
                        showConfirmButton: false,
                    });
                    router.reload({ only: ["checklists"] });
                } else if (result.isDenied) {
                    const newRes = await axios.post(
                        route("surveillance.pre-checklist.promote", item.id),
                        { force_new: true, qr_code: qrCode }
                    );
                    await Swal.fire({
                        icon: "success",
                        title: "Alta Oficial Completada",
                        text: newRes.data.message,
                        timer: 2200,
                        showConfirmButton: false,
                    });
                    router.reload({ only: ["checklists"] });
                }
            } else {
                Swal.fire({
                    icon: "error",
                    title: "No se pudo dar de alta",
                    text: payload?.message || "Verifica que el operador ya cuente con QR/documentación.",
                });
            }
        } finally {
            setPromotingId(null);
        }
    };

    const handleQrModalSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!qrModalItem || !qrInput.trim()) return;
        setQrChecking(true);
        try {
            const res = await axios.post(
                route("surveillance.pre-checklist.verify", qrModalItem.id),
                { qr_code: qrInput.trim() }
            );
            const doc: DocumentationCheck = res.data.documentation_check;
            if (doc.documented && doc.order) {
                const currentItem = qrModalItem;
                const code = qrInput.trim();
                setQrModalItem(null);
                setQrInput("");

                const confirm = await Swal.fire({
                    icon: "success",
                    title: `QR Válido: ${doc.order.folio}`,
                    html: `
                        <div class="text-sm text-left space-y-1">
                            <p><strong>Operador en orden:</strong> ${doc.order.operator_name}</p>
                            <p><strong>Tracto:</strong> ${doc.order.tractor_plate}</p>
                            <p><strong>Cliente:</strong> ${doc.order.client_name || "-"}</p>
                            ${doc.warning ? `<p class="text-amber-700 mt-2">${doc.warning}</p>` : ""}
                        </div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: "Dar de alta oficial ahora",
                    cancelButtonText: "Solo validar",
                });

                if (confirm.isConfirmed) {
                    await handlePromote(currentItem, code);
                } else {
                    router.reload({ only: ["checklists"] });
                }
            } else {
                Swal.fire({
                    icon: "warning",
                    title: "QR no válido o sin orden activa",
                    text: doc.warning || "No se encontró una orden activa con ese código.",
                });
            }
        } catch (err: any) {
            Swal.fire({
                icon: "error",
                title: "Error al validar QR",
                text: err?.response?.data?.message || "Error inesperado.",
            });
        } finally {
            setQrChecking(false);
        }
    };

    const handleDelete = (item: ChecklistItem) => {
        Swal.fire({
            icon: "warning",
            title: "¿Eliminar del checklist?",
            text: `Se quitará a ${item.operator_name} de la lista previa.`,
            showCancelButton: true,
            confirmButtonText: "Sí, eliminar",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#dc2626",
        }).then((res) => {
            if (res.isConfirmed) {
                router.delete(route("surveillance.pre-checklist.destroy", item.id), {
                    preserveScroll: true,
                });
            }
        });
    };

    return (
        <DashboardLayout user={auth.user} header="Checklist Pre-Entrada de Operadores">
            <Head title="Checklist Pre-Entrada - Vigilancia" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Top Navigation Bar */}
                <div className="flex flex-wrap items-center justify-between gap-4 bg-white rounded-2xl px-5 py-3.5 shadow-sm border border-slate-100">
                    <Link
                        href={route("surveillance.index")}
                        className="inline-flex items-center gap-2 text-sm font-bold text-slate-600 hover:text-indigo-700 transition-colors"
                    >
                        <ArrowLeft className="w-4 h-4" />
                        <span>Volver a Vigilancia</span>
                    </Link>

                    <div className="flex items-center gap-2 text-xs font-bold text-slate-500">
                        <ClipboardCheck className="w-4 h-4 text-emerald-600" />
                        <span>Módulo Independiente de Alta Previa</span>
                    </div>
                </div>

                {/* Form Card: First-Time Operator Registration */}
                <div className="bg-white rounded-3xl shadow-lg border border-slate-100 p-6 sm:p-8">
                    <div className="flex items-center gap-3 mb-6">
                        <div className="p-3 rounded-2xl bg-emerald-100 text-emerald-700">
                            <UserPlus className="w-6 h-6" />
                        </div>
                        <div>
                            <h2 className="text-xl font-black text-slate-900 uppercase tracking-tight">
                                Nuevo Registro en Checklist Pre-Entrada
                            </h2>
                            <p className="text-xs font-medium text-slate-500">
                                Registra al operador por primera vez, toma foto de las placas para leerlas en texto y valida su QR antes del alta oficial.
                            </p>
                        </div>
                    </div>

                    <form onSubmit={handleSubmit} className="space-y-5">
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            {/* Nombre del operador (texto libre sin consultar ExitOperator) */}
                            <div className="lg:col-span-2">
                                <label className="block text-xs font-black uppercase text-slate-600 mb-1">
                                    Nombre del Operador *
                                </label>
                                <input
                                    type="text"
                                    value={data.operator_name}
                                    onChange={(e) => setData("operator_name", e.target.value)}
                                    placeholder="Nombre completo del operador nuevo"
                                    required
                                    className="w-full rounded-xl border-slate-300 text-sm font-semibold uppercase focus:border-indigo-500 focus:ring-indigo-500"
                                />
                                {errors.operator_name && (
                                    <p className="text-xs text-red-600 mt-1">{errors.operator_name}</p>
                                )}
                            </div>

                            {/* No. Económico */}
                            <div>
                                <label className="block text-xs font-black uppercase text-slate-600 mb-1">
                                    No. Económico
                                </label>
                                <input
                                    type="text"
                                    value={data.economic_number}
                                    onChange={(e) => setData("economic_number", e.target.value)}
                                    placeholder="Ej. ECO-104"
                                    className="w-full rounded-xl border-slate-300 text-sm font-semibold uppercase focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </div>

                            {/* Línea de transporte */}
                            <div>
                                <label className="block text-xs font-black uppercase text-slate-600 mb-1">
                                    Línea de Transporte *
                                </label>
                                <input
                                    type="text"
                                    value={data.transport_line}
                                    onChange={(e) => setData("transport_line", e.target.value)}
                                    placeholder="Nombre de la línea"
                                    required
                                    className="w-full rounded-xl border-slate-300 text-sm font-semibold uppercase focus:border-indigo-500 focus:ring-indigo-500"
                                />
                                {errors.transport_line && (
                                    <p className="text-xs text-red-600 mt-1">{errors.transport_line}</p>
                                )}
                            </div>

                            {/* Fecha de inspección */}
                            <div>
                                <label className="block text-xs font-black uppercase text-slate-600 mb-1">
                                    Fecha de Inspección *
                                </label>
                                <input
                                    type="date"
                                    value={data.inspection_date}
                                    onChange={(e) => setData("inspection_date", e.target.value)}
                                    required
                                    className="w-full rounded-xl border-slate-300 text-sm font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </div>

                            {/* Hora de inspección */}
                            <div>
                                <label className="block text-xs font-black uppercase text-slate-600 mb-1">
                                    Hora de Inspección *
                                </label>
                                <input
                                    type="time"
                                    value={data.inspection_time}
                                    onChange={(e) => setData("inspection_time", e.target.value)}
                                    required
                                    className="w-full rounded-xl border-slate-300 text-sm font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </div>
                        </div>

                        {/* Plates + Camera OCR Section */}
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
                            {/* Placas Tracto */}
                            <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                                <label className="block text-xs font-black uppercase text-slate-700">
                                    Placas Tracto *
                                </label>
                                <div className="flex gap-2">
                                    <input
                                        type="text"
                                        value={data.tractor_plate}
                                        readOnly
                                        placeholder="Se llena con foto..."
                                        required
                                        className="flex-1 rounded-xl border-slate-300 bg-slate-100 text-slate-700 text-sm font-black uppercase cursor-not-allowed focus:ring-0 focus:border-slate-300"
                                    />
                                    <input
                                        ref={tractorInputRef}
                                        type="file"
                                        accept="image/*"
                                        capture="environment"
                                        className="hidden"
                                        onChange={(e) =>
                                            handlePlatePhoto("tractor", e.target.files?.[0] || null)
                                        }
                                    />
                                    <button
                                        type="button"
                                        onClick={() => openCamera("tractor")}
                                        disabled={ocrLoadingField === "tractor"}
                                        className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-60"
                                        title="Tomar foto y leer placa"
                                    >
                                        {ocrLoadingField === "tractor" ? (
                                            <Loader2 className="w-4 h-4 animate-spin" />
                                        ) : (
                                            <Camera className="w-4 h-4" />
                                        )}
                                        <span>Foto</span>
                                    </button>
                                </div>
                                {previews.tractor && (
                                    <img
                                        src={previews.tractor}
                                        alt="Placa tracto"
                                        className="h-20 w-full object-cover rounded-xl border border-slate-200"
                                    />
                                )}
                                {errors.tractor_plate && (
                                    <p className="text-xs text-red-600">{errors.tractor_plate}</p>
                                )}
                            </div>

                            {/* Placas Remolque 1 */}
                            <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                                <label className="block text-xs font-black uppercase text-slate-700">
                                    Placas Remolque 1 *
                                </label>
                                <div className="flex gap-2">
                                    <input
                                        type="text"
                                        value={data.trailer_plate_1}
                                        readOnly
                                        placeholder="Se llena con foto..."
                                        required
                                        className="flex-1 rounded-xl border-slate-300 bg-slate-100 text-slate-700 text-sm font-black uppercase cursor-not-allowed focus:ring-0 focus:border-slate-300"
                                    />
                                    <input
                                        ref={trailer1InputRef}
                                        type="file"
                                        accept="image/*"
                                        capture="environment"
                                        className="hidden"
                                        onChange={(e) =>
                                            handlePlatePhoto("trailer1", e.target.files?.[0] || null)
                                        }
                                    />
                                    <button
                                        type="button"
                                        onClick={() => openCamera("trailer1")}
                                        disabled={ocrLoadingField === "trailer1"}
                                        className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-60"
                                        title="Tomar foto y leer placa"
                                    >
                                        {ocrLoadingField === "trailer1" ? (
                                            <Loader2 className="w-4 h-4 animate-spin" />
                                        ) : (
                                            <Camera className="w-4 h-4" />
                                        )}
                                        <span>Foto</span>
                                    </button>
                                </div>
                                {previews.trailer1 && (
                                    <img
                                        src={previews.trailer1}
                                        alt="Placa remolque 1"
                                        className="h-20 w-full object-cover rounded-xl border border-slate-200"
                                    />
                                )}
                                {errors.trailer_plate_1 && (
                                    <p className="text-xs text-red-600">{errors.trailer_plate_1}</p>
                                )}
                            </div>

                            {/* Full Checkbox + Placas Remolque 2 */}
                            <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                                <div className="flex items-center justify-between">
                                    <label className="text-xs font-black uppercase text-slate-700">
                                        ¿Es Full? (Doble Remolque)
                                    </label>
                                    <input
                                        type="checkbox"
                                        checked={data.is_full}
                                        onChange={(e) => {
                                            setData("is_full", e.target.checked);
                                            if (!e.target.checked) {
                                                setData("trailer_plate_2", "");
                                                setData("trailer_plate_2_photo", null);
                                                setPreviews((prev) => ({
                                                    ...prev,
                                                    trailer2: undefined,
                                                }));
                                            }
                                        }}
                                        className="h-5 w-5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                    />
                                </div>

                                {data.is_full ? (
                                    <>
                                        <div className="flex gap-2">
                                            <input
                                                type="text"
                                                value={data.trailer_plate_2}
                                                readOnly
                                                placeholder="Se llena con foto..."
                                                required={data.is_full}
                                                className="flex-1 rounded-xl border-slate-300 bg-slate-100 text-slate-700 text-sm font-black uppercase cursor-not-allowed focus:ring-0 focus:border-slate-300"
                                            />
                                            <input
                                                ref={trailer2InputRef}
                                                type="file"
                                                accept="image/*"
                                                capture="environment"
                                                className="hidden"
                                                onChange={(e) =>
                                                    handlePlatePhoto(
                                                        "trailer2",
                                                        e.target.files?.[0] || null
                                                    )
                                                }
                                            />
                                            <button
                                                type="button"
                                                onClick={() => openCamera("trailer2")}
                                                disabled={ocrLoadingField === "trailer2"}
                                                className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-60"
                                            >
                                                {ocrLoadingField === "trailer2" ? (
                                                    <Loader2 className="w-4 h-4 animate-spin" />
                                                ) : (
                                                    <Camera className="w-4 h-4" />
                                                )}
                                                <span>Foto</span>
                                            </button>
                                        </div>
                                        {previews.trailer2 && (
                                            <img
                                                src={previews.trailer2}
                                                alt="Placa remolque 2"
                                                className="h-20 w-full object-cover rounded-xl border border-slate-200"
                                            />
                                        )}
                                    </>
                                ) : (
                                    <p className="text-xs text-slate-400 italic pt-2">
                                        Marca la casilla si la unidad trae segundo remolque.
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex justify-end pt-2">
                            <button
                                type="submit"
                                disabled={processing || ocrLoadingField !== null}
                                className="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs uppercase tracking-wider shadow-lg shadow-emerald-200 transition-all cursor-pointer disabled:opacity-50"
                            >
                                {processing ? (
                                    <Loader2 className="w-4 h-4 animate-spin" />
                                ) : (
                                    <ClipboardCheck className="w-4 h-4" />
                                )}
                                <span>Guardar en Checklist</span>
                            </button>
                        </div>
                    </form>
                </div>

                {/* Checklist Pending Operators Table */}
                <div className="bg-white rounded-3xl shadow-lg border border-slate-100 overflow-hidden">
                    <div className="px-6 py-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-slate-50/70">
                        <div className="flex items-center gap-2.5">
                            <Truck className="w-5 h-5 text-indigo-700" />
                            <h3 className="text-base font-black text-slate-900 uppercase">
                                Operadores en Checklist ({checklists.length})
                            </h3>
                        </div>
                        <button
                            type="button"
                            onClick={() => router.reload({ only: ["checklists"] })}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            <RefreshCw className="w-3.5 h-3.5" />
                            <span>Actualizar Estado</span>
                        </button>
                    </div>

                    {checklists.length === 0 ? (
                        <div className="p-12 text-center text-slate-400 text-sm font-medium">
                            No hay operadores pendientes en el checklist previo.
                        </div>
                    ) : (
                        <div className="divide-y divide-slate-100">
                            {checklists.map((item) => {
                                const isDoc = item.documentation_check?.documented;
                                const order = item.documentation_check?.order;
                                const warning = item.documentation_check?.warning;

                                return (
                                    <div
                                        key={item.id}
                                        className="p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4 hover:bg-slate-50/50 transition-colors"
                                    >
                                        <div className="space-y-2 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-base font-black text-slate-900">
                                                    {item.operator_name}
                                                </span>
                                                {item.is_full && (
                                                    <span className="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[10px] font-black uppercase">
                                                        FULL
                                                    </span>
                                                )}
                                                {isDoc ? (
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-black">
                                                        <CheckCircle2 className="w-3.5 h-3.5" />
                                                        Documentado (QR: {order?.folio})
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 text-xs font-black">
                                                        <Clock className="w-3.5 h-3.5" />
                                                        Pendiente de QR / Sin documentar
                                                    </span>
                                                )}
                                            </div>

                                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs text-slate-600">
                                                <div>
                                                    <span className="font-bold text-slate-400">Línea: </span>
                                                    <span className="font-semibold">{item.transport_line}</span>
                                                </div>
                                                <div>
                                                    <span className="font-bold text-slate-400">Eco: </span>
                                                    <span className="font-semibold">{item.economic_number || "-"}</span>
                                                </div>
                                                <div>
                                                    <span className="font-bold text-slate-400">Inspección: </span>
                                                    <span className="font-semibold">
                                                        {item.inspection_date} {item.inspection_time}
                                                    </span>
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-3 text-xs">
                                                <span className="px-2.5 py-1 rounded-lg bg-slate-100 font-black text-slate-800">
                                                    Tracto: {item.tractor_plate}
                                                </span>
                                                <span className="px-2.5 py-1 rounded-lg bg-slate-100 font-black text-slate-800">
                                                    Rem 1: {item.trailer_plate_1}
                                                </span>
                                                {item.is_full && item.trailer_plate_2 && (
                                                    <span className="px-2.5 py-1 rounded-lg bg-slate-100 font-black text-slate-800">
                                                        Rem 2: {item.trailer_plate_2}
                                                    </span>
                                                )}
                                            </div>

                                            {warning && (
                                                <div className="flex items-center gap-1.5 text-xs font-semibold text-amber-700 bg-amber-50 px-3 py-1.5 rounded-xl border border-amber-200 w-fit">
                                                    <ShieldAlert className="w-4 h-4 shrink-0" />
                                                    <span>{warning}</span>
                                                </div>
                                            )}
                                        </div>

                                        {/* Actions */}
                                        <div className="flex flex-wrap items-center gap-2 shrink-0">
                                            <button
                                                type="button"
                                                onClick={() => handleDelete(item)}
                                                className="p-2 rounded-xl bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 cursor-pointer"
                                                title="Eliminar del checklist"
                                            >
                                                <Trash2 className="w-4 h-4" />
                                            </button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            </div>

            {/* Live Camera Modal for Instant Plate Capture */}
            {cameraField && (
                <div className="fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-xs flex items-center justify-center p-4">
                    <div className="bg-white rounded-3xl max-w-lg w-full p-5 shadow-2xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-black text-slate-900 uppercase">
                                Capturar Foto de Placa (
                                {cameraField === "tractor"
                                    ? "Tracto"
                                    : cameraField === "trailer1"
                                    ? "Remolque 1"
                                    : "Remolque 2"}
                                )
                            </h3>
                            <button
                                type="button"
                                onClick={closeCamera}
                                className="p-1.5 rounded-lg hover:bg-slate-100 text-slate-500 cursor-pointer"
                            >
                                <X className="w-5 h-5" />
                            </button>
                        </div>

                        {cameraError ? (
                            <div className="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-800 space-y-3">
                                <p className="font-semibold">{cameraError}</p>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const f = cameraField;
                                        closeCamera();
                                        if (f === "tractor") tractorInputRef.current?.click();
                                        if (f === "trailer1") trailer1InputRef.current?.click();
                                        if (f === "trailer2") trailer2InputRef.current?.click();
                                    }}
                                    className="px-4 py-2 rounded-xl bg-indigo-600 text-white font-bold cursor-pointer"
                                >
                                    Seleccionar imagen manualmente
                                </button>
                            </div>
                        ) : (
                            <>
                                <div className="relative rounded-2xl overflow-hidden bg-black aspect-video flex items-center justify-center">
                                    <video
                                        ref={videoRef}
                                        autoPlay
                                        playsInline
                                        muted
                                        className="w-full h-full object-cover"
                                    />
                                    <div
                                        ref={guideRef}
                                        className="pointer-events-none absolute inset-x-10 inset-y-12 border-2 border-dashed border-emerald-400/90 rounded-xl flex items-end justify-center pb-1.5"
                                    >
                                        <span className="bg-black/60 text-emerald-300 text-[10px] font-bold px-2 py-0.5 rounded">
                                            Centra la placa aquí
                                        </span>
                                    </div>
                                </div>

                                <div className="flex items-center justify-between gap-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            const f = cameraField;
                                            closeCamera();
                                            if (f === "tractor") tractorInputRef.current?.click();
                                            if (f === "trailer1") trailer1InputRef.current?.click();
                                            if (f === "trailer2") trailer2InputRef.current?.click();
                                        }}
                                        className="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700 cursor-pointer"
                                    >
                                        Subir archivo
                                    </button>

                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={closeCamera}
                                            className="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700 cursor-pointer"
                                        >
                                            Cancelar
                                        </button>
                                        <button
                                            type="button"
                                            onClick={captureFromCamera}
                                            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-black text-white shadow-lg cursor-pointer"
                                        >
                                            <Camera className="w-4 h-4" />
                                            <span>Tomar Foto y Leer</span>
                                        </button>
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            )}

        </DashboardLayout>
    );
}
