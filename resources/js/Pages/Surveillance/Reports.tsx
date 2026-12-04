import React, { useMemo, useState } from "react";
import { Head, Link, router, usePage } from "@inertiajs/react";
import {
    ArrowLeft,
    Calendar,
    FileSpreadsheet,
    Filter,
    Printer,
    Search,
} from "lucide-react";

interface CancelledEntryRow {
    id: number;
    operator_name: string;
    tractor_plate: string;
    trailer_plate: string;
    transport_line: string;
    economic_number: string;
    folios: string[];
    clients: string[];
    products: string[];
    entry_at: string;
    cancelled_at: string;
    reason: string;
    cancelled_by: string;
}

export default function Reports({
    filters,
    rows = [],
}: {
    auth: any;
    filters: { start_date: string; end_date: string };
    rows: CancelledEntryRow[];
}) {
    const { tenant } = usePage<any>().props;
    const [startDate, setStartDate] = useState(filters?.start_date || "");
    const [endDate, setEndDate] = useState(filters?.end_date || "");
    const [search, setSearch] = useState("");

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route("surveillance.reports.index"),
            { start_date: startDate, end_date: endDate },
            { preserveState: true, preserveScroll: true }
        );
    };

    const filteredRows = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return rows;
        return rows.filter((r) => {
            const haystack = [
                r.operator_name,
                r.tractor_plate,
                r.trailer_plate,
                r.transport_line,
                r.reason,
                r.cancelled_by,
                ...(r.folios || []),
                ...(r.clients || []),
                ...(r.products || []),
            ]
                .join(" ")
                .toLowerCase();
            return haystack.includes(q);
        });
    }, [rows, search]);

    const formatPrintDate = () => {
        if (!startDate) return "";
        const formatOne = (dStr: string) => {
            const parts = dStr.split("-");
            if (parts.length === 3) return `${parts[2]}/${parts[1]}/${parts[0]}`;
            return dStr;
        };
        if (endDate && endDate !== startDate) {
            return `DEL ${formatOne(startDate)} AL ${formatOne(endDate)}`;
        }
        return formatOne(startDate);
    };

    return (
        <div className="min-h-screen bg-slate-100 print:bg-white text-slate-900">
            <Head title="Reporte de Entradas Canceladas - Vigilancia Física" />

            {/* Top Control Bar (Hidden on Print) */}
            <div className="print:hidden sticky top-0 z-50 bg-white border-b border-gray-200 shadow-sm px-4 sm:px-6 py-3 space-y-3">
                <div className="max-w-[1700px] mx-auto flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <Link
                            href={route("surveillance.index")}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold uppercase transition-colors"
                        >
                            <ArrowLeft className="w-4 h-4" />
                            <span>Regresar</span>
                        </Link>
                        <div>
                            <h1 className="text-sm sm:text-base font-black text-gray-900 uppercase">
                                Reporte de Entradas Canceladas
                            </h1>
                            <p className="text-[11px] text-gray-500 font-medium">
                                Vigilancia Física • Base de Datos de Cancelaciones
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        <a
                            href={route("surveillance.reports.export", {
                                start_date: startDate,
                                end_date: endDate,
                                search,
                            })}
                            className="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-black uppercase tracking-wider shadow-md transition-all"
                        >
                            <FileSpreadsheet className="w-4 h-4" />
                            <span>Exportar a Excel</span>
                        </a>

                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="inline-flex items-center gap-2 px-4 py-2 bg-red-700 hover:bg-red-800 text-white rounded-xl text-xs font-black uppercase tracking-wider shadow-md transition-all cursor-pointer"
                        >
                            <Printer className="w-4 h-4" />
                            <span>Imprimir Reporte</span>
                        </button>
                    </div>
                </div>

                {/* Filter Controls Row */}
                <form
                    onSubmit={handleFilterSubmit}
                    className="max-w-[1700px] mx-auto bg-slate-50 border border-slate-200 rounded-2xl p-3 flex flex-wrap items-end gap-3"
                >
                    <div className="flex-1 min-w-[150px]">
                        <label className="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1">
                            Fecha Inicial
                        </label>
                        <div className="relative flex items-center bg-white border border-slate-300 rounded-xl px-3 py-1.5 focus-within:border-indigo-500 shadow-sm">
                            <Calendar className="w-4 h-4 text-slate-400 mr-2 flex-shrink-0" />
                            <input
                                type="date"
                                value={startDate}
                                onChange={(e) => setStartDate(e.target.value)}
                                className="w-full border-0 p-0 text-xs font-bold text-slate-800 focus:ring-0 cursor-pointer"
                            />
                        </div>
                    </div>

                    <div className="flex-1 min-w-[150px]">
                        <label className="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1">
                            Fecha Final
                        </label>
                        <div className="relative flex items-center bg-white border border-slate-300 rounded-xl px-3 py-1.5 focus-within:border-indigo-500 shadow-sm">
                            <Calendar className="w-4 h-4 text-slate-400 mr-2 flex-shrink-0" />
                            <input
                                type="date"
                                value={endDate}
                                onChange={(e) => setEndDate(e.target.value)}
                                className="w-full border-0 p-0 text-xs font-bold text-slate-800 focus:ring-0 cursor-pointer"
                            />
                        </div>
                    </div>

                    <div className="flex-[2] min-w-[240px]">
                        <label className="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1">
                            Buscar (Operador, Placas, Folio, Motivo)
                        </label>
                        <div className="relative flex items-center bg-white border border-slate-300 rounded-xl px-3 py-1.5 focus-within:border-indigo-500 shadow-sm">
                            <Search className="w-4 h-4 text-slate-400 mr-2 flex-shrink-0" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Filtrar resultados..."
                                className="w-full border-0 p-0 text-xs font-bold text-slate-800 focus:ring-0"
                            />
                        </div>
                    </div>

                    <button
                        type="submit"
                        className="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-black uppercase tracking-wider shadow-sm transition-all flex items-center gap-1.5 flex-shrink-0 cursor-pointer"
                    >
                        <Filter className="w-3.5 h-3.5" />
                        <span>Filtrar</span>
                    </button>
                </form>
            </div>

            {/* Printable Report Sheet */}
            <div className="py-6 print:py-0 px-2 sm:px-4">
                <div className="w-full max-w-[1450px] mx-auto bg-white p-6 print:p-2 border print:border-none shadow-md print:shadow-none min-h-[800px]">
                    {/* RED HEADER BANNER */}
                    <div className="bg-[#990000] text-white flex items-center justify-between px-4 py-3 border border-[#990000] relative">
                        <div className="w-32 h-14 bg-white/95 rounded p-1 flex items-center justify-center flex-shrink-0">
                            <img
                                src={tenant?.logo || "/images/logo_proagro.png"}
                                alt="Logo"
                                className="max-h-full max-w-full object-contain"
                                onError={(e: any) => {
                                    e.target.onerror = null;
                                    e.target.src = "/images/LOG.png";
                                }}
                            />
                        </div>

                        <div className="flex-1 text-center pr-4 sm:pr-16">
                            <h1 className="text-xs sm:text-sm md:text-base font-black tracking-wider uppercase">
                                DEPARTAMENTO DE VIGILANCIA FÍSICA
                            </h1>
                            <h2 className="text-[11px] sm:text-xs font-black tracking-wider uppercase mt-0.5">
                                ENTRADAS CANCELADAS
                            </h2>
                            <div className="text-[9.5px] font-black uppercase tracking-wider mt-1 text-yellow-200">
                                {formatPrintDate()}
                            </div>
                        </div>
                    </div>

                    {/* MAIN DATA TABLE */}
                    <div className="w-full overflow-x-auto mt-0 border-t-0">
                        <table className="w-full border-collapse border border-black text-[9px] leading-tight text-center">
                            <thead>
                                <tr className="bg-[#dcdcdc] text-black uppercase font-black text-[8.5px]">
                                    <th className="border border-black px-1.5 py-2 whitespace-normal w-24">
                                        FECHA / HORA CANCELACIÓN
                                    </th>
                                    <th className="border border-black px-1.5 py-2 whitespace-normal w-24">
                                        FECHA / HORA ENTRADA
                                    </th>
                                    <th className="border border-black px-1.5 py-2 whitespace-normal w-24">
                                        ÓRDENES / FOLIOS
                                    </th>
                                    <th className="border border-black px-2 py-2 whitespace-normal min-w-[120px]">
                                        PRODUCTO
                                    </th>
                                    <th className="border border-black px-2 py-2 whitespace-normal min-w-[140px]">
                                        NOMBRE DE OPERADOR
                                    </th>
                                    <th className="border border-black px-2 py-2 whitespace-normal min-w-[120px]">
                                        LÍNEA TRANSPORTISTA
                                    </th>
                                    <th className="border border-black px-2 py-2 whitespace-normal min-w-[120px]">
                                        CLIENTE
                                    </th>
                                    <th className="border border-black px-1.5 py-2 whitespace-normal w-20">
                                        PLACAS TRACTO
                                    </th>
                                    <th className="border border-black px-1.5 py-2 whitespace-normal w-20">
                                        PLACAS REMOLQUE
                                    </th>
                                    <th className="border border-black px-2 py-2 whitespace-normal min-w-[160px]">
                                        MOTIVO DE CANCELACIÓN
                                    </th>
                                    <th className="border border-black px-2 py-2 whitespace-normal w-28">
                                        REGISTRÓ
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-black">
                                {filteredRows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={11}
                                            className="border border-black py-8 text-center text-gray-500 font-bold text-xs uppercase"
                                        >
                                            No se encontraron registros de entradas canceladas con los filtros seleccionados.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredRows.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="bg-rose-50/40 hover:bg-rose-50 transition-colors"
                                        >
                                            <td className="border border-black px-1.5 py-2 whitespace-nowrap font-bold text-rose-900">
                                                {row.cancelled_at}
                                            </td>
                                            <td className="border border-black px-1.5 py-2 whitespace-nowrap">
                                                {row.entry_at}
                                            </td>
                                            <td className="border border-black px-1.5 py-2 font-bold font-mono text-black">
                                                {row.folios && row.folios.length > 0
                                                    ? row.folios.join(", ")
                                                    : "S/O"}
                                            </td>
                                            <td className="border border-black px-2 py-2 uppercase font-medium">
                                                {row.products && row.products.length > 0
                                                    ? row.products.join(", ")
                                                    : "N/A"}
                                            </td>
                                            <td className="border border-black px-2 py-2 uppercase font-bold text-gray-900">
                                                {row.operator_name}
                                            </td>
                                            <td className="border border-black px-2 py-2 uppercase font-medium">
                                                {row.transport_line}
                                            </td>
                                            <td className="border border-black px-2 py-2 uppercase font-medium">
                                                {row.clients && row.clients.length > 0
                                                    ? row.clients.join(", ")
                                                    : "N/A"}
                                            </td>
                                            <td className="border border-black px-1.5 py-2 font-mono font-bold uppercase">
                                                {row.tractor_plate}
                                            </td>
                                            <td className="border border-black px-1.5 py-2 font-mono font-bold uppercase">
                                                {row.trailer_plate || "N/A"}
                                            </td>
                                            <td className="border border-black px-2 py-2 text-left">
                                                <span className="inline-block px-1.5 py-0.5 rounded bg-rose-600 text-white font-black text-[8px] uppercase mr-1">
                                                    CANCELADA
                                                </span>
                                                <span className="text-[8.5px] font-bold text-rose-900 leading-snug">
                                                    {row.reason}
                                                </span>
                                            </td>
                                            <td className="border border-black px-2 py-2 uppercase font-medium">
                                                {row.cancelled_by}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* TOTALS SUMMARY TABLE & STAMP */}
                    <div className="mt-4 flex flex-wrap items-start justify-between gap-6">
                        <div className="w-60">
                            <table className="w-full border-collapse border border-black text-[10px]">
                                <tbody>
                                    <tr>
                                        <td className="border border-black bg-[#dcdcdc] px-3 py-1.5 font-black uppercase text-black w-36">
                                            CANCELADAS
                                        </td>
                                        <td className="border border-black bg-[#990000] text-white px-3 py-1.5 font-black text-center text-xs">
                                            {filteredRows.length}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        {/* STAMP (SELLO OFICIAL) */}
                        <div className="flex-1 flex justify-center py-2">
                            <div className="w-36 h-36 rounded-full border-2 border-black flex flex-col items-center justify-center p-2 text-center text-black relative select-none shadow-inner bg-white">
                                <div className="absolute inset-1 rounded-full border border-black pointer-events-none"></div>
                                <span className="text-[7.5px] font-black uppercase tracking-widest text-[#990000]">
                                    PRO AGROINDUSTRIA
                                </span>
                                <div className="my-1 py-0.5 px-2 bg-[#990000] text-white text-[9px] font-black uppercase tracking-wider rounded-sm">
                                    ENTRADA CANCELADA
                                </div>
                                <span className="text-[8px] font-black tracking-widest">
                                    DJDH
                                </span>
                                <span className="text-[7.5px] font-black uppercase tracking-wider text-black mt-0.5">
                                    VIGILANCIA FÍSICA
                                </span>
                            </div>
                        </div>

                        <div className="w-72"></div>
                    </div>

                    {/* SIGNATURE SECTION */}
                    <div className="mt-14 pt-4">
                        <div className="w-80">
                            <div className="border-t-2 border-black pt-1.5">
                                <p className="font-bold text-xs text-black">
                                    C. José Alfredo Fernández Jiadan
                                </p>
                                <p className="text-[11px] text-gray-700">
                                    Jefe de Vigilancia Física
                                </p>
                                <p className="text-[11px] text-gray-700">
                                    Pro- Agroindustria
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Print Styles */}
            <style>{`
                @media print {
                    @page {
                        size: landscape;
                        margin: 8mm 6mm;
                    }
                    body {
                        background: white !important;
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                }
            `}</style>
        </div>
    );
}
