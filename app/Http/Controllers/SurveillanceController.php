<?php

namespace App\Http\Controllers;

use App\Models\AccessLog;
use App\Models\VesselOperator;
use App\Models\ExitOperator;
use App\Models\ShipmentOrder;
use App\Models\Client;
use App\Models\Product;
use App\Models\OperatorVetoLog;
use App\Models\ClientOperatorAssignment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;
use App\Exports\SimpleArrayExport;
use App\Helpers\OperationalTimeHelper;
use Maatwebsite\Excel\Facades\Excel;

class SurveillanceController extends Controller
{
    /**
     * Main Surveillance Hub with 2 Cards: Control de Accesos y Salidas de Operadores
     */
    public function index()
    {
        $this->consolidateInPlantOperatorLogs();
        $pendingCount = AccessLog::whereIn('status', ['pending', 'rejected'])->count();
        $inPlantCount = AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->count();
        $vetoedCount = ExitOperator::where('status', 'vetoed')->count();

        return Inertia::render('Surveillance/Index', [
            'pending_count'  => $pendingCount,
            'in_plant_count' => $inPlantCount,
            'vetoed_count'   => $vetoedCount,
        ]);
    }

    /**
     * Submodule 1: Control de Accesos (Registro Escaneo, Pendientes, Historial)
     */
    public function accessIndex()
    {
        $this->consolidateInPlantOperatorLogs();
        $pending = AccessLog::with(['subject', 'user', 'shipmentOrders'])
            ->whereIn('status', ['pending', 'rejected'])
            ->orderBy('created_at', 'desc')
            ->get();

        $inPlantCount = AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->count();

        return Inertia::render('Surveillance/Access', [
            'pending_logs'   => $pending,
            'in_plant_count' => $inPlantCount,
            'history'        => AccessLog::with([
                'subject',
                'user',
                'shipmentOrders.client',
                'shipmentOrders.items.product',
                'shipmentOrders.origin',
            ])
                ->where('status', 'completed')
                ->whereNotNull('exit_at')
                ->orderBy('exit_at', 'desc')
                ->paginate(15)
        ]);
    }

    /**
     * Helper to resolve the active weight ticket for a ShipmentOrder
     */
    private function resolveOrderTicket($order)
    {
        if (!$order) return null;
        if ($order->weight_ticket && $order->weight_ticket->weighing_status !== 'cancelled') {
            return $order->weight_ticket;
        }
        if ($order->relationLoaded('loadingOrders')) {
            foreach ($order->loadingOrders as $lo) {
                if ($lo->weight_ticket && $lo->weight_ticket->weighing_status !== 'cancelled') {
                    return $lo->weight_ticket;
                }
            }
        }
        return $order->weight_ticket;
    }

    /**
     * Helper: Determine if a ShipmentOrder is completed (final destare ticket registered/generated)
     * or exempt from blocking exit (cancelled).
     */
    private function isOrderCompleted($order): bool
    {
        if (!$order) return true;

        // If order is cancelled, it is exempt and does not block exit
        if ($order->status === 'cancelled') {
            return true;
        }

        // Completed / closed order status
        if (in_array($order->status, ['completed', 'closed'])) {
            return true;
        }

        // Scale destare marked completed
        if (($order->destare_status ?? '') === 'completed') {
            return true;
        }

        // Final destare weight ticket registered and generated (weigh_out_at is present and status is completed)
        $ticket = $this->resolveOrderTicket($order);
        if ($ticket) {
            if ($ticket->weighing_status === 'completed' && !empty($ticket->weigh_out_at)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if a ShipmentOrder belongs to the Ammonia (Amoníaco) workflow.
     */
    private function isAmmoniaOrder(?ShipmentOrder $order): bool
    {
        if (!$order) {
            return false;
        }

        $folio = strtoupper(trim((string) ($order->folio ?? '')));
        if ($folio !== '' && (preg_match('/^PA\d{4}-AMO-\d+/i', $folio) || str_contains($folio, '-AMO-'))) {
            return true;
        }

        $prodText = mb_strtoupper(trim((string) (is_string($order->product) ? $order->product : ($order->product?->name ?? ''))), 'UTF-8');
        if ($prodText !== '' && (
            str_contains($prodText, 'AMONIACO') || 
            str_contains($prodText, 'AMONÍACO') || 
            str_contains($prodText, 'NH3') ||
            str_contains($prodText, 'SERVICIO DE CARGA')
        )) {
            return true;
        }

        $soFolio = strtoupper(trim((string) ($order->sales_order?->folio ?? '')));
        if ($soFolio !== '' && (str_starts_with($soFolio, 'OV-AMO') || str_contains($soFolio, '-AMO'))) {
            return true;
        }

        $soProd = mb_strtoupper(trim((string) ($order->sales_order?->product?->name ?? '')), 'UTF-8');
        if ($soProd !== '' && (
            str_contains($soProd, 'AMONIACO') || 
            str_contains($soProd, 'AMONÍACO') || 
            str_contains($soProd, 'NH3') ||
            str_contains($soProd, 'SERVICIO DE CARGA')
        )) {
            return true;
        }

        if ($order->relationLoaded('items') && $order->items) {
            foreach ($order->items as $item) {
                $itemProd = mb_strtoupper(trim((string) ($item->product?->name ?? '')), 'UTF-8');
                if ($itemProd !== '' && (
                    str_contains($itemProd, 'AMONIACO') || 
                    str_contains($itemProd, 'AMONÍACO') || 
                    str_contains($itemProd, 'NH3') ||
                    str_contains($itemProd, 'SERVICIO DE CARGA')
                )) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Submodule 2: Salidas de Operadores (En Planta, Vincular Órdenes y Dar Salida)
     */
    /**
     * Consolidate duplicate in-plant access logs for the same operator.
     * Keeps the most recent log as primary, merges all active shipment orders into it,
     * and marks older redundant in-plant logs as completed/closed.
     */
    public function consolidateInPlantOperatorLogs()
    {
        // 1. Clean up duplicate empty logs for operators who already have an in-plant entry with orders
        $inPlantWithOrdersOpIds = AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->whereHas('shipmentOrders')
            ->pluck('subject_id')
            ->filter()
            ->toArray();

        if (!empty($inPlantWithOrdersOpIds)) {
            AccessLog::where('status', 'in_plant')
                ->whereNull('exit_at')
                ->whereIn('subject_id', $inPlantWithOrdersOpIds)
                ->whereDoesntHave('shipmentOrders')
                ->delete();
        }

        // 1.1 Clean up phantom / orphan pending access logs that have no orders and no valid operator
        $pendingLogsWithoutOrders = AccessLog::whereIn('status', ['pending', 'in_plant'])
            ->whereNull('exit_at')
            ->whereDoesntHave('shipmentOrders')
            ->get();

        foreach ($pendingLogsWithoutOrders as $pLog) {
            $subj = $pLog->subject;
            $name = strtoupper(trim($subj?->operator_name ?? $subj?->name ?? ''));
            $plate = strtoupper(trim($subj?->tractor_plate ?? ''));
            if (empty($name) || in_array($name, ['N/A', 'S/P'])) {
                if (empty($plate) || in_array($plate, ['S/P', 'N/A', 'S/N'])) {
                    $pLog->shipmentOrders()->detach();
                    $pLog->delete();
                    if ($subj && $subj instanceof ExitOperator) {
                        if (!$subj->clientAssignments()->exists() && !ShipmentOrder::where('operator_name', $subj->name)->exists()) {
                            $subj->clients()->detach();
                            $subj->delete();
                        }
                    }
                }
            }
        }

        // Clean up orphan ExitOperators that have no name, dummy plate S/P, and no assignments/orders
        ExitOperator::where(function ($q) {
            $q->whereNull('name')->orWhereIn('name', ['N/A', 'S/P', '']);
        })->where(function ($q) {
            $q->whereNull('tractor_plate')->orWhereIn('tractor_plate', ['S/P', 'N/A', 'S/N', '']);
        })->whereDoesntHave('clientAssignments')
          ->whereDoesntHave('accessLogs')
          ->delete();

        // 2. Find all active in-plant logs
        $inPlantLogs = AccessLog::with(['subject', 'shipmentOrders'])
            ->where('status', 'in_plant')
            ->whereNull('exit_at')
            ->orderBy('id', 'desc')
            ->get();

        // Group by operator identity (subject_type + operator name + tractor plate)
        $grouped = [];
        foreach ($inPlantLogs as $log) {
            $subj = $log->subject;
            $name = strtoupper(trim($subj?->operator_name ?? $subj?->name ?? ''));
            $plate = strtoupper(trim($subj?->tractor_plate ?? ''));
            $groupKey = !empty($name) ? ($log->subject_type . '|' . $name . '|' . $plate) : ($log->subject_type . '|' . $log->subject_id);

            $grouped[$groupKey][] = $log;
        }

        foreach ($grouped as $key => $logsInGroup) {
            if (count($logsInGroup) <= 1) {
                continue;
            }

            // Primary log is the newest one (first in descending id order)
            $primaryLog = $logsInGroup[0];
            $mergedOrderIds = [];

            foreach ($logsInGroup as $log) {
                $orderIds = $log->shipmentOrders
                    ->whereNotIn('status', ['closed', 'cancelled'])
                    ->pluck('id')
                    ->toArray();
                foreach ($orderIds as $oid) {
                    if (!in_array($oid, $mergedOrderIds)) {
                        $mergedOrderIds[] = $oid;
                    }
                }
            }

            if (!empty($mergedOrderIds)) {
                $primaryLog->shipmentOrders()->sync($mergedOrderIds);
            }

            $latestEntry = collect($logsInGroup)->max('entry_at');
            if ($latestEntry && $latestEntry > $primaryLog->entry_at) {
                $primaryLog->update(['entry_at' => $latestEntry]);
            }

            // Close duplicate older logs
            for ($i = 1; $i < count($logsInGroup); $i++) {
                $dupLog = $logsInGroup[$i];
                $dupLog->shipmentOrders()->detach();
                $dupLog->update([
                    'status'  => 'completed',
                    'exit_at' => $primaryLog->entry_at ?? Carbon::now(),
                    'notes'   => trim(($dupLog->notes ? $dupLog->notes . ' | ' : '') . "Consolidado en registro #{$primaryLog->id}"),
                ]);
            }
        }
    }

    /**
     * Submodule 2: Salidas de Operadores (En Planta, Vincular Órdenes y Dar Salida)
     */
    public function exitsIndex()
    {
        // Para órdenes de Amoniaco (PA2026-AMO-...) que no pasan a Vigilancia al entrar pero ya pasaron por Tara en Báscula,
        // asegurar que cuenten con su registro in_plant en AccessLog para poder darles Salida al finalizar su Destare.
        $ammoniaOrdersInPlant = ShipmentOrder::whereNotIn('status', ['cancelled', 'closed'])
            ->where(function ($q) {
                $q->where('folio', 'like', 'PA%-AMO-%')
                  ->orWhere('product', 'like', '%AMON%')
                  ->orWhere('product', 'like', '%SERVICIO DE CARGA%');
            })
            ->where(function ($q) {
                $q->whereHas('weight_ticket', fn($w) => $w->where('weighing_status', '!=', 'cancelled'))
                  ->orWhereHas('loadingOrders.weight_ticket', fn($w) => $w->where('weighing_status', '!=', 'cancelled'));
            })
            ->whereDoesntHave('accessLogs', function ($q) {
                $q->where(function ($sq) {
                    $sq->where('access_logs.status', 'in_plant')->whereNull('access_logs.exit_at');
                })->orWhere('access_logs.notes', 'like', '%[ENTRADA CANCELADA:%');
            })
            ->with(['weight_ticket', 'loadingOrders.weight_ticket'])
            ->get();

        foreach ($ammoniaOrdersInPlant as $amoOrder) {
            if (!empty($amoOrder->operator_name)) {
                $opSubject = ExitOperator::firstOrCreate(
                    ['name' => $amoOrder->operator_name],
                    [
                        'tractor_plate' => $amoOrder->tractor_plate ?? 'S/P',
                        'trailer_plate' => $amoOrder->trailer_plate ?? 'S/P',
                        'economic_number' => $amoOrder->economic_number ?? $amoOrder->unit_number ?? 'S/N',
                        'transport_line' => $amoOrder->transport_company ?? 'N/A',
                        'license' => $amoOrder->license_number ?? 'N/A',
                        'status' => 'active',
                    ]
                );
                $ticket = $this->resolveOrderTicket($amoOrder);
                $entryAt = $ticket?->weigh_in_at ?? $amoOrder->created_at ?? Carbon::now();

                $existingLog = AccessLog::where('status', 'in_plant')
                    ->whereNull('exit_at')
                    ->where('subject_id', $opSubject->id)
                    ->where('subject_type', 'App\Models\ExitOperator')
                    ->latest('id')
                    ->first();

                if ($existingLog) {
                    $existingLog->shipmentOrders()->syncWithoutDetaching([$amoOrder->id]);
                } else {
                    $newLog = AccessLog::create([
                        'subject_id' => $opSubject->id,
                        'subject_type' => 'App\Models\ExitOperator',
                        'status' => 'in_plant',
                        'entry_at' => $entryAt,
                        'checklist_passed' => true,
                        'user_id' => auth()->id(),
                        'notes' => "Ingreso por Báscula (Proceso Amoniaco) - OE {$amoOrder->folio}",
                    ]);
                    $newLog->shipmentOrders()->sync([$amoOrder->id]);
                }
            }
        }

        $this->consolidateInPlantOperatorLogs();

        $logs = AccessLog::with([
            'subject',
            'user',
            'shipmentOrders' => function ($q) {
                $q->whereNotIn('shipment_orders.status', ['closed']);
            },
            'shipmentOrders.items.product',
            'shipmentOrders.client',
            'shipmentOrders.weight_ticket',
            'shipmentOrders.loadingOrders.weight_ticket',
            'shipmentOrders.origin'
        ])
            ->whereIn('status', ['in_plant', 'pending'])
            ->whereNull('exit_at')
            ->orderByRaw("CASE WHEN status = 'in_plant' THEN 1 ELSE 2 END")
            ->orderByRaw("COALESCE(entry_at, created_at) desc")
            ->get();

        $mappedLogs = $logs->map(function ($log) {
            $uncompletedFolios = [];
            $hasSader = false;
            $activeOrders = $log->shipmentOrders->whereNotIn('status', ['closed']);
            $orders = $activeOrders->map(function ($order) use (&$uncompletedFolios, &$hasSader) {
                $isCompleted = $this->isOrderCompleted($order);
                $isCancelled = ($order->status === 'cancelled');
                $hasDestare  = $isCompleted && !$isCancelled;
                $consignedTo = strtoupper(trim($order->consigned_to ?? ''));
                $clientName  = strtoupper(trim($order->client?->business_name ?? $order->client?->name ?? $order->client_name ?? ''));
                $destination = strtoupper(trim($order->destination ?? ''));

                $isSader     = (strpos($consignedTo, 'SADER') !== false) ||
                               (strpos($clientName, 'SADER') !== false) ||
                               (strpos($destination, 'SADER') !== false);

                if ($isSader) {
                    $hasSader = true;
                }

                if (!$isCompleted && !$isCancelled) {
                    $uncompletedFolios[] = $order->folio ?? $order->id;
                }

                return [
                    'id'             => $order->id,
                    'folio'          => $order->folio ?? $order->id,
                    'status'         => $order->status,
                    'destare_status' => $order->destare_status ?? 'pending',
                    'is_completed'   => $isCompleted,
                    'is_cancelled'   => $isCancelled,
                    'has_destare'    => $hasDestare,
                    'is_sader'       => $isSader,
                    'consigned_to'   => $order->consigned_to ?? 'N/A',
                    'client'         => $order->client?->business_name ?? $order->client?->name ?? $order->client_name ?? 'N/A',
                    'client_name'    => $order->client_name ?? $order->client?->business_name ?? $order->client?->name ?? 'N/A',
                    'destination'    => $order->destination ?? 'N/A',
                    'product'        => $order->items->first()?->product?->name ?? $order->product ?? 'N/A',
                    'quantity'       => $order->items->sum('quantity') ?: ($order->programmed_tons ?? 0),
                    'origin'         => $order->origin?->name ?? $order->origin ?? 'N/A',
                    'unit_type'      => $order->unit_type ?? 'N/A',
                ];
            });

            $hasOrders = $orders->count() > 0;
            $isPending = ($log->status === 'pending') || !$hasOrders;
            $unitType = $log->subject?->unit_type ?: ($orders->first()['unit_type'] ?? 'N/A');

            $log->current_status = $isPending ? 'pending' : 'in_plant';
            $log->status_label = $isPending ? 'Por Ingresar' : 'Dentro de Planta';
            $log->unit_type = $unitType;
            $log->shipment_orders_data = $orders->values()->all();
            $log->shipment_orders = $orders->values()->all();
            $log->setRelation('shipmentOrders', $orders);
            $log->can_exit = !$isPending && $orders->count() > 0 && empty($uncompletedFolios);
            $log->uncompleted_folios = $uncompletedFolios;
            $log->has_sader_orders = $hasSader;

            return $log;
        });

        // Ensure 1 unique entry per operator log (and exclude phantom entries without orders or valid operator)
        $uniqueLogs = $mappedLogs->unique(function ($log) {
            $name = strtoupper(trim($log->subject?->operator_name ?? $log->subject?->name ?? ''));
            $plate = strtoupper(trim($log->subject?->tractor_plate ?? ''));
            return !empty($name) ? ($name . '|' . $plate) : ('LOG_' . $log->id);
        })->filter(function ($log) {
            $hasOrders = !empty($log->shipment_orders_data) && count($log->shipment_orders_data) > 0;
            $name = strtoupper(trim($log->subject?->operator_name ?? $log->subject?->name ?? ''));
            $plate = strtoupper(trim($log->subject?->tractor_plate ?? ''));
            if (!$hasOrders && (empty($name) || in_array($name, ['N/A', 'S/P'])) && (empty($plate) || in_array($plate, ['S/P', 'N/A', 'S/N']))) {
                return false;
            }
            return true;
        })->values();

        // Also identify active documented orders whose operators have not entered yet ("Por Ingresar")
        $knownOpNames = $uniqueLogs->map(function ($log) {
            return strtoupper(trim($log->subject?->operator_name ?? $log->subject?->name ?? ''));
        })->filter()->all();
        $knownPlates = $uniqueLogs->map(function ($log) {
            return strtoupper(trim($log->subject?->tractor_plate ?? ''));
        })->filter()->all();

        $unenteredOrders = ShipmentOrder::with(['client', 'items.product', 'origin'])
            ->whereNotIn('status', ['cancelled', 'closed', 'completed'])
            ->where('folio', 'not like', '%-AMO-%')
            ->where('folio', 'not like', 'AMO-%')
            ->where(function ($q) {
                $q->whereNull('product')
                  ->orWhere(function ($p) {
                      $p->where('product', 'not like', '%AMON%')
                        ->where('product', 'not like', '%NH3%')
                        ->where('product', 'not like', '%SERVICIO DE CARGA%');
                  });
            })
            ->whereDoesntHave('accessLogs', function ($q) {
                $q->where(function ($sq) {
                    $sq->where('access_logs.status', 'in_plant')->whereNull('access_logs.exit_at');
                })->orWhere('access_logs.notes', 'like', '%[ENTRADA CANCELADA:%');
            })
            ->orderBy('created_at', 'desc')
            ->get()
            ->filter(function ($order) use ($knownOpNames, $knownPlates) {
                // Las órdenes de Amoníaco no entran a la cola de "Por Ingresar" de Vigilancia;
                // solo deben aparecer una vez que sean escaneadas / ingresadas con AccessLog
                if ($this->isAmmoniaOrder($order)) {
                    return false;
                }
                $op = strtoupper(trim($order->operator_name ?? ''));
                $plate = strtoupper(trim($order->tractor_plate ?? ''));
                if (!empty($op) && in_array($op, $knownOpNames)) return false;
                if (!empty($plate) && in_array($plate, $knownPlates)) return false;
                return true;
            });

        $pendingFromOrders = $unenteredOrders->groupBy(function ($order) {
            $name = strtoupper(trim($order->operator_name ?? ''));
            $plate = strtoupper(trim($order->tractor_plate ?? ''));
            return !empty($name) ? ($name . '|' . $plate) : ('ORDER_' . $order->id);
        })->map(function ($groupedOrders) {
            $firstOrder = $groupedOrders->first();
            $ordersMapped = $groupedOrders->map(function ($order) {
                $consignedTo = strtoupper(trim($order->consigned_to ?? ''));
                $clientName  = strtoupper(trim($order->client?->business_name ?? $order->client?->name ?? $order->client_name ?? ''));
                $destination = strtoupper(trim($order->destination ?? ''));
                $isSader     = (strpos($consignedTo, 'SADER') !== false) ||
                               (strpos($clientName, 'SADER') !== false) ||
                               (strpos($destination, 'SADER') !== false);

                return [
                    'id'             => $order->id,
                    'folio'          => $order->folio ?? $order->id,
                    'status'         => $order->status,
                    'destare_status' => $order->destare_status ?? 'pending',
                    'is_completed'   => false,
                    'is_cancelled'   => false,
                    'has_destare'    => false,
                    'is_sader'       => $isSader,
                    'consigned_to'   => $order->consigned_to ?? 'N/A',
                    'client'         => $order->client?->business_name ?? $order->client?->name ?? $order->client_name ?? 'N/A',
                    'client_name'    => $order->client_name ?? $order->client?->business_name ?? $order->client?->name ?? 'N/A',
                    'destination'    => $order->destination ?? 'N/A',
                    'product'        => $order->items->first()?->product?->name ?? $order->product ?? 'N/A',
                    'quantity'       => $order->items->sum('quantity') ?: ($order->programmed_tons ?? 0),
                    'origin'         => $order->origin?->name ?? 'N/A',
                    'unit_type'      => $order->unit_type ?? 'N/A',
                ];
            })->values()->all();

            $unitType = $firstOrder->unit_type ?: 'N/A';

            return (object)[
                'id'                   => 'order-' . $firstOrder->id,
                'is_virtual'           => true,
                'status'               => 'pending',
                'current_status'       => 'pending',
                'status_label'         => 'Por Ingresar',
                'unit_type'            => $unitType,
                'entry_at'             => null,
                'created_at'           => $firstOrder->created_at ? $firstOrder->created_at->toISOString() : null,
                'subject'              => (object)[
                    'operator_name'   => $firstOrder->operator_name ?: 'N/A',
                    'name'            => $firstOrder->operator_name ?: 'N/A',
                    'license'         => $firstOrder->driver_license ?: 'N/A',
                    'tractor_plate'   => $firstOrder->tractor_plate ?: 'S/P',
                    'trailer_plate'   => $firstOrder->trailer_plate ?: '',
                    'economic_number' => $firstOrder->economic_number ?: 'S/N',
                    'transport_line'  => $firstOrder->transporter_line ?: ($firstOrder->client?->business_name ?: ''),
                    'unit_type'       => $unitType,
                ],
                'shipment_orders_data' => $ordersMapped,
                'shipment_orders'      => $ordersMapped,
                'can_exit'             => false,
                'uncompleted_folios'   => [],
                'has_sader_orders'     => collect($ordersMapped)->contains('is_sader', true),
            ];
        })->values();

        $allUnits = $uniqueLogs->concat($pendingFromOrders)->values();

        $inPlantCount = $allUnits->where('current_status', 'in_plant')->count();
        $pendingCount = $allUnits->where('current_status', 'pending')->count();

        return Inertia::render('Surveillance/Exits', [
            'in_plant'       => $allUnits,
            'in_plant_count' => $inPlantCount,
            'pending_count'  => $pendingCount,
        ]);
    }

    /**
     * Helper to query active & valid ShipmentOrders for an operator (ExitOperator or VesselOperator)
     * (Takes only orders in pending / destaradas, strictly excluding cancelled, closed, completed,
     * and orders that are ALREADY linked to an active in-plant AccessLog).
     */
    private function queryAvailableOrdersForOperator($subject, $type, array $excludedOrderIds = null)
    {
        if (!$subject) {
            return [];
        }

        if ($excludedOrderIds === null) {
            // Exclude orders that are currently inside the plant with active AccessLogs
            $excludedOrderIds = \DB::table('access_log_shipment_order')
                ->join('access_logs', 'access_logs.id', '=', 'access_log_shipment_order.access_log_id')
                ->where('access_logs.status', 'in_plant')
                ->whereNull('access_logs.exit_at')
                ->pluck('access_log_shipment_order.shipment_order_id')
                ->toArray();
        }

        $operatorName = trim($subject->name ?? $subject->operator_name ?? '');
        $tractorPlate = trim($subject->tractor_plate ?? '');
        $economicNumber = trim($subject->economic_number ?? '');
        $subjectId = $subject->id ?? null;

        $query = ShipmentOrder::whereNotIn('status', ['cancelled', 'closed', 'completed']);

        if (!empty($excludedOrderIds)) {
            $query->whereNotIn('id', $excludedOrderIds);
        }

        return $query->where(function ($q) use ($subject, $type, $operatorName, $tractorPlate, $economicNumber, $subjectId) {
                if ($type === 'App\Models\ExitOperator' && $subjectId) {
                    $q->whereHas('loadingOrders', fn($lq) => $lq->where('exit_operator_id', $subjectId));
                } elseif ($type === 'App\Models\VesselOperator' && $subjectId) {
                    $q->whereHas('loadingOrders', fn($lq) => $lq->where('vessel_operator_id', $subjectId));
                }

                if (!empty($operatorName) && !empty($tractorPlate)) {
                    $q->orWhere(function ($sq) use ($operatorName, $tractorPlate) {
                        $sq->where('operator_name', 'like', "%{$operatorName}%")
                           ->where('tractor_plate', 'like', "%{$tractorPlate}%");
                    });
                }
                if (!empty($tractorPlate) && !in_array(strtoupper($tractorPlate), ['S/P', 'N/A', 'SP', 'NA', '-'])) {
                    $q->orWhere('tractor_plate', $tractorPlate);
                }
                if (!empty($operatorName) && !in_array(strtoupper($operatorName), ['N/A', 'SIN ASIGNAR', '-'])) {
                    $q->orWhere('operator_name', 'like', "%{$operatorName}%");
                }
                if (!empty($economicNumber) && !in_array(strtoupper($economicNumber), ['S/N', 'N/A', 'SN', 'NA', '-'])) {
                    $q->orWhere('economic_number', $economicNumber);
                }
            })
            ->with(['client', 'items.product', 'origin', 'weight_ticket', 'loadingOrders.weight_ticket'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get()
            ->filter(function ($o) {
                // Filter out already completed / destaradas or cancelled orders
                return !$this->isOrderCompleted($o) && $o->status !== 'cancelled';
            })
            ->values()
            ->map(function ($o) {
                $consignedTo = strtoupper(trim($o->consigned_to ?? ''));
                $clientName  = strtoupper(trim($o->client?->business_name ?? $o->client?->name ?? $o->client_name ?? ''));
                $destination = strtoupper(trim($o->destination ?? ''));

                $isSader = (strpos($consignedTo, 'SADER') !== false) ||
                           (strpos($clientName, 'SADER') !== false) ||
                           (strpos($destination, 'SADER') !== false);

                return [
                    'id'             => $o->id,
                    'folio'          => $o->folio ?? $o->id,
                    'status'         => $o->status,
                    'destare_status' => $o->destare_status ?? 'pending',
                    'is_completed'   => false,
                    'is_cancelled'   => false,
                    'has_destare'    => false,
                    'is_sader'       => $isSader,
                    'consigned_to'   => $o->consigned_to ?? 'N/A',
                    'client'         => $o->client?->business_name ?? $o->client?->name ?? $o->client_name ?? 'N/A',
                    'client_name'    => $o->client_name ?? $o->client?->business_name ?? $o->client?->name ?? 'N/A',
                    'destination'    => $o->destination ?? 'N/A',
                    'product'        => $o->items->first()?->product?->name ?? $o->product ?? 'N/A',
                    'quantity'       => $o->items->sum('quantity') ?: ($o->programmed_tons ?? 0),
                    'origin'         => $o->origin?->name ?? $o->origin ?? 'N/A',
                ];
            });
    }

    /**
     * Valida si un operador de salida cuenta con asignaciones válidas pendientes de destare.
     * Si todas sus asignaciones ya están destaradas y cuenta con salida en vigilancia,
     * no se permite el ingreso. Si tiene más de una asignación y alguna aún no está destarada,
     * se permite el ingreso.
     *
     * @param ExitOperator|mixed $subject
     * @return string|null Mensaje de error si está bloqueado, o null si está permitido
     */
    private function validateOperatorAssignmentsForEntry($subject): ?string
    {
        if (!$subject) {
            return null;
        }

        $unitTypeUpper = strtoupper(trim((string) ($subject->unit_type ?? '')));
        if (str_contains($unitTypeUpper, 'PIPA')) {
            return null;
        }

        $candidateOperatorIds = [$subject->id];
        $opName = trim($subject->name ?? '');
        $cleanPlate = preg_replace('/[^A-Za-z0-9]/', '', $subject->tractor_plate ?? '');

        if (!empty($opName)) {
            $sameNameIds = ExitOperator::where('name', $opName)->pluck('id')->toArray();
            $candidateOperatorIds = array_unique(array_merge($candidateOperatorIds, $sameNameIds));
        }
        if (!empty($cleanPlate)) {
            $samePlateIds = ExitOperator::whereRaw("REPLACE(REPLACE(tractor_plate, '-', ''), ' ', '') = ?", [$cleanPlate])->pluck('id')->toArray();
            $candidateOperatorIds = array_unique(array_merge($candidateOperatorIds, $samePlateIds));
        }

        $assignments = ClientOperatorAssignment::whereIn('operator_id', $candidateOperatorIds)
            ->whereNotNull('sales_order_id')
            ->get();

        if ($assignments->isEmpty()) {
            return 'El operador no cuenta con asignación.';
        }

        // Revisar si el operador tiene al menos UNA asignación pendiente de destarar / procesar
        $hasPendingAssignment = $assignments->contains(function ($assignment) {
            $status = strtolower(trim((string)($assignment->destare_status ?? '')));
            if (!empty($status) && $status !== 'pending') {
                return false;
            }

            // Verificar también si la OE vinculada a esta asignación ya fue destarada o cerrada
            if (!empty($assignment->shipment_order_id)) {
                $oe = ShipmentOrder::with(['weight_ticket', 'loadingOrders.weight_ticket'])
                    ->find($assignment->shipment_order_id);
                if ($oe && $oe->status !== 'cancelled' && $this->isOrderCompleted($oe)) {
                    return false;
                }
            }

            return true;
        });

        // Si tiene al menos una asignación sin destarar, SE PERMITE el ingreso
        if ($hasPendingAssignment) {
            return null;
        }

        // Si todas sus asignaciones ya están destaradas, verificar si ya se le marcó salida en vigilancia (excluyendo entradas canceladas)
        $hasMarkedExit = AccessLog::whereIn('subject_id', $candidateOperatorIds)
            ->where(function ($q) {
                $q->where('subject_type', 'App\Models\ExitOperator')
                  ->orWhere('subject_type', 'like', '%ExitOperator%');
            })
            ->whereNotNull('exit_at')
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere('notes', 'not like', '%[ENTRADA CANCELADA:%');
            })
            ->exists();

        // Si ya cuenta con salida en vigilancia o todas sus asignaciones fueron destaradas
        if ($hasMarkedExit || $assignments->isNotEmpty()) {
            return 'Acceso no permitido: La asignación del operador ya fue destarada y cuenta con salida registrada en vigilancia. No cuenta con asignaciones pendientes por cargar.';
        }

        return null;
    }

    /**
     * API to get available orders for an existing AccessLog (used in Salidas submodule)
     */
    public function getAvailableOrders($logId)
    {
        $log = AccessLog::with('subject')->findOrFail($logId);
        $subject = $log->subject;
        $type = $log->subject_type;

        // Exclude orders linked to OTHER active in-plant logs (allow this log's current orders)
        $inPlantOtherOrderIds = \DB::table('access_log_shipment_order')
            ->join('access_logs', 'access_logs.id', '=', 'access_log_shipment_order.access_log_id')
            ->where('access_logs.status', 'in_plant')
            ->where('access_logs.id', '!=', $logId)
            ->whereNull('access_logs.exit_at')
            ->pluck('access_log_shipment_order.shipment_order_id')
            ->toArray();

        $orders = $this->queryAvailableOrdersForOperator($subject, $type, $inPlantOtherOrderIds);
        $linkedOrderIds = $log->shipmentOrders()->pluck('shipment_orders.id')->toArray();

        return response()->json([
            'orders'           => $orders,
            'linked_order_ids' => $linkedOrderIds,
        ]);
    }

    /**
     * API to search/scan operator and create pending log
     */
    public function scan(Request $request)
    {
        $rawQr = $request->input('qr');
        $qr = strtoupper(trim($rawQr ?? ''));
        $normalized = str_replace(['?', "'", '-', '|'], '_', $qr);

        $subject = null;
        $type = null;

        if (preg_match('/^OP[_\-\s]?EXIT[_\-\s]*(\d+)/i', $normalized, $matches)) {
            $id = (int) $matches[1];
            $subject = ExitOperator::find($id);
            $type = 'App\Models\ExitOperator';
        } elseif (str_starts_with($normalized, 'OP_EXIT')) {
            $id = (int) filter_var($normalized, FILTER_SANITIZE_NUMBER_INT);
            $subject = ExitOperator::find($id);
            $type = 'App\Models\ExitOperator';
        } elseif (str_starts_with($qr, 'OP') || preg_match('/^OP[_\-\s]*(\d+)/i', $normalized)) {
            // Rejection: Dock/Vessel operators are strictly not permitted in Surveillance
            return response()->json([
                'error' => 'Los operadores de muelle no tienen acceso por este módulo de Vigilancia. Solo se permite escanear a operadores de salida.'
            ], 422);
        } elseif (is_numeric(trim($rawQr ?? ''))) {
            $id = (int) trim($rawQr);
            $subject = ExitOperator::find($id);
            if ($subject) {
                $type = 'App\Models\ExitOperator';
            } else {
                $vesselOp = VesselOperator::find($id);
                if ($vesselOp) {
                    return response()->json([
                        'error' => 'El ID ingresado corresponde a un operador de muelle. En este módulo de Vigilancia solo se permite registrar a operadores de salida.'
                    ], 422);
                }
                return response()->json(['error' => "Operador de salida con ID {$id} no encontrado."], 404);
            }
        } else {
            return response()->json([
                'error' => "Formato no reconocido. Recibido: '{$rawQr}'. Solo se permite escanear códigos QR de operadores de salida (OP_EXIT)."
            ], 422);
        }

        if (!$subject) {
            return response()->json(['error' => "Operador no encontrado."], 404);
        }

        if (isset($subject->status) && $subject->status === 'vetoed') {
            return response()->json(['error' => "ESTE OPERADOR SE ENCUENTRA VETADO."], 403);
        }

        // Validación: si el operador de salida no cuenta con asignación válida o sus asignaciones ya fueron destaradas y cuenta con salida
        if ($type === 'App\Models\ExitOperator' || $subject instanceof ExitOperator) {
            $assignmentError = $this->validateOperatorAssignmentsForEntry($subject);
            if ($assignmentError) {
                return response()->json([
                    'error' => $assignmentError
                ], 422);
            }
        }

        // Check if currently inside (In Plant)
        $activeLog = AccessLog::where('subject_id', $subject->id)
            ->where('subject_type', $type)
            ->where('status', 'in_plant')
            ->whereNull('exit_at')
            ->first();

        if ($activeLog) {
            return response()->json(['error' => "El operador ya se encuentra en planta."], 422);
        }

        // Check if already pending
        $pendingLog = AccessLog::where('subject_id', $subject->id)
            ->where('subject_type', $type)
            ->where('status', 'pending')
            ->first();

        if ($pendingLog) {
            return response()->json(['error' => "El operador ya está en la lista de espera (Pendientes)."], 422);
        }

        // Query active ShipmentOrders (excluding cancelled and closed)
        $availableOrders = $this->queryAvailableOrdersForOperator($subject, $type);

        // Create Pending Log
        $pendingAccessLog = AccessLog::create([
            'subject_id'   => $subject->id,
            'subject_type' => $type,
            'status'       => 'pending',
            'user_id'      => auth()->id()
        ]);

        return response()->json([
            'message'          => 'Operador agregado a la lista de pendientes.',
            'subject'          => $subject,
            'log'              => $pendingAccessLog,
            'available_orders' => $availableOrders,
        ]);
    }

    /**
     * Attach selected ShipmentOrders to an AccessLog (1 to 3 orders).
     * POST /surveillance/{logId}/orders
     */
    public function attachOrders(Request $request, $logId)
    {
        $request->validate([
            'order_ids'   => 'required|array|min:1|max:3',
            'order_ids.*' => 'required|string|exists:shipment_orders,id',
        ]);

        $log = AccessLog::findOrFail($logId);
        $log->shipmentOrders()->sync($request->order_ids);
        $log->update([
            'entry_at' => Carbon::now(),
        ]);

        return back()->with('success', 'Órdenes de embarque vinculadas correctamente.');
    }

    /**
     * Authorize Entry or Hold (from pending)
     */
    public function store(Request $request)
    {
        $request->validate([
            'log_id'     => 'required|exists:access_logs,id',
            'authorized' => 'nullable|boolean',
            'action'     => 'nullable|string',
            'notes'      => 'nullable|string',
        ]);

        $log = AccessLog::findOrFail($request->log_id);

        if ($request->action === 'hold') {
            $log->update([
                'status'  => 'pending',
                'notes'   => $request->notes,
                'user_id' => auth()->id()
            ]);
            return back()->with('success', 'Motivo de espera guardado correctamente.');
        }

        if ($request->authorized) {
            if ($log->subject && ($log->subject_type === 'App\Models\ExitOperator' || $log->subject instanceof ExitOperator)) {
                $assignmentError = $this->validateOperatorAssignmentsForEntry($log->subject);
                if ($assignmentError) {
                    return back()->with('error', $assignmentError);
                }
            }

            $log->update([
                'status'           => 'in_plant',
                'entry_at'         => Carbon::now(),
                'checklist_passed' => true,
                'user_id'          => auth()->id()
            ]);

            return back()->with('success', 'Acceso autorizado correctamente.');
        } else {
            $log->update([
                'status'  => 'rejected',
                'notes'   => $request->notes,
                'user_id' => auth()->id()
            ]);
            return back()->with('warning', 'Acceso denegado.');
        }
    }

    /**
     * Delete / Cancel access log (when cancelling entry from Exits, records reason, closes trip like an exit, and adds to Exits Report)
     */
    public function destroy(Request $request, $id)
    {
        $reason = trim((string) $request->input('reason', ''));
        $now = Carbon::now();

        if (str_starts_with((string) $id, 'order-')) {
            $orderId = substr((string) $id, 6);
            $firstOrder = ShipmentOrder::findOrFail($orderId);
            $opName = trim((string) ($firstOrder->operator_name ?? ''));
            $tractorPlate = trim((string) ($firstOrder->tractor_plate ?? ''));

            // Find all active unentered orders for this same operator/unit
            $groupedOrdersQuery = ShipmentOrder::whereNotIn('status', ['cancelled', 'closed', 'completed']);
            if (!empty($opName)) {
                $groupedOrdersQuery->where('operator_name', $opName);
                if (!empty($tractorPlate) && $tractorPlate !== 'S/P') {
                    $groupedOrdersQuery->where('tractor_plate', $tractorPlate);
                }
            } else {
                $groupedOrdersQuery->where('id', $firstOrder->id);
            }
            $groupedOrders = $groupedOrdersQuery->get();
            if ($groupedOrders->isEmpty()) {
                $groupedOrders = collect([$firstOrder]);
            }

            $subject = null;
            if (!empty($opName)) {
                $subject = ExitOperator::where('name', $opName)->first();
            }
            if (!$subject && !empty($tractorPlate) && $tractorPlate !== 'S/P') {
                $subject = ExitOperator::where('tractor_plate', $tractorPlate)->first();
            }
            if (!$subject && !empty($opName)) {
                $subject = ExitOperator::firstOrCreate(
                    ['name' => $opName],
                    [
                        'tractor_plate'   => $tractorPlate ?: 'S/P',
                        'trailer_plate'   => $firstOrder->trailer_plate ?? 'S/P',
                        'economic_number' => $firstOrder->economic_number ?? 'S/N',
                        'transport_line'  => $firstOrder->transporter_line ?? $firstOrder->transport_company ?? 'N/A',
                        'license'         => $firstOrder->driver_license ?? 'N/A',
                        'unit_type'       => $firstOrder->unit_type ?? 'N/A',
                        'status'          => 'active',
                    ]
                );
            }

            $cancelReasonText = $reason !== '' ? $reason : 'Entrada cancelada en vigilancia';
            $log = AccessLog::create([
                'subject_id'       => $subject?->id,
                'subject_type'     => $subject ? ExitOperator::class : null,
                'status'           => 'completed',
                'entry_at'         => $firstOrder->created_at ?? $now,
                'exit_at'          => $now,
                'checklist_passed' => false,
                'user_id'          => auth()->id(),
                'notes'            => "[ENTRADA CANCELADA: {$cancelReasonText}]",
            ]);

            $orderIds = $groupedOrders->pluck('id')->toArray();
            $log->shipmentOrders()->sync($orderIds);

            $operatorName = $opName ?: ($subject?->name ?? 'Operador');
            return back()->with('success', "Se canceló la entrada del operador {$operatorName} y se registró el motivo en el reporte de salidas.");
        }

        $log = AccessLog::with(['subject', 'shipmentOrders'])->findOrFail($id);
        $operatorName = $log->subject?->operator_name ?? $log->subject?->name ?? 'Operador';

        // If a cancellation reason was provided (or if the log is already in_plant / has orders in Exits module),
        // cancel only the entry (keeping ShipmentOrders and Assignments active so the operator can be scanned again)
        // and record the cancelled entry in the Exits Report.
        if ($reason !== '' || $log->status === 'in_plant' || $log->shipmentOrders->isNotEmpty()) {
            $cancelReasonText = $reason !== '' ? $reason : 'Entrada cancelada en vigilancia';
            $cancelNote = "[ENTRADA CANCELADA: {$cancelReasonText}]";
            $notes = $log->notes ? ($log->notes . " | " . $cancelNote) : $cancelNote;

            // Ensure any unlinked active orders for this operator are linked to this log so the report shows them and they don't stay in Exits as "Por Ingresar"
            $linkedOrderIds = $log->shipmentOrders->pluck('id')->toArray();
            if ($log->subject) {
                $opName = trim((string) ($log->subject->operator_name ?? $log->subject->name ?? ''));
                $tractorPlate = trim((string) ($log->subject->tractor_plate ?? ''));
                if (!empty($opName)) {
                    $extraOrdersQuery = ShipmentOrder::whereNotIn('status', ['cancelled', 'closed', 'completed'])
                        ->where('operator_name', $opName);
                    if (!empty($tractorPlate) && $tractorPlate !== 'S/P') {
                        $extraOrdersQuery->where('tractor_plate', $tractorPlate);
                    }
                    $extraOrderIds = $extraOrdersQuery->pluck('id')->toArray();
                    if (!empty($extraOrderIds)) {
                        $linkedOrderIds = array_values(array_unique(array_merge($linkedOrderIds, $extraOrderIds)));
                        $log->shipmentOrders()->sync($linkedOrderIds);
                    }
                }
            }

            $log->update([
                'entry_at' => $log->entry_at ?? $log->created_at ?? $now,
                'exit_at'  => $now,
                'status'   => 'completed',
                'notes'    => $notes,
            ]);

            return back()->with('success', "Se canceló la entrada del operador {$operatorName} y se registró el motivo en el reporte de salidas.");
        }

        // Fallback for deleting a pending/rejected log in Access module without reason
        $log->shipmentOrders()->detach();
        $log->delete();

        return back()->with('success', "Se eliminó el registro del operador {$operatorName}.");
    }

    /**
     * Register Exit (with manual timestamp) and auto-close linked shipment orders
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'exit_at'          => 'required|date',
            'order_id'         => 'nullable|string',
            'convoy_number'    => 'nullable|string',
            'convoy_validated' => 'nullable|boolean',
        ]);

        $log = AccessLog::with(['shipmentOrders.weight_ticket', 'shipmentOrders.loadingOrders.weight_ticket', 'shipmentOrders.client', 'subject'])->findOrFail($id);

        if ($log->exit_at && $log->status === 'completed') {
            return back()->with('error', 'Este registro ya tiene salida marcada.');
        }

        $orderId = $request->input('order_id');

        if ($orderId) {
            // Check out a specific completed ShipmentOrder
            $order = ShipmentOrder::with(['client', 'weight_ticket', 'loadingOrders.weight_ticket'])->find($orderId);
            if (!$order) {
                return back()->with('error', 'Orden de embarque no encontrada.');
            }

            // Validate that this specific order is completed (or cancelled)
            if (!$this->isOrderCompleted($order)) {
                $folio = $order->folio ?? $order->id;
                return back()->with('error', "No se puede dar salida: La orden de embarque [{$folio}] no ha completado el pesaje/destare en báscula.");
            }

            // Validate SADER Convoy if this specific order is SADER
            $consignedTo = strtoupper(trim($order->consigned_to ?? ''));
            $clientName  = strtoupper(trim($order->client?->business_name ?? $order->client?->name ?? $order->client_name ?? ''));
            $destination = strtoupper(trim($order->destination ?? ''));
            $isSader     = (strpos($consignedTo, 'SADER') !== false) ||
                           (strpos($clientName, 'SADER') !== false) ||
                           (strpos($destination, 'SADER') !== false);

            if ($isSader) {
                $convoyNumber = trim($request->input('convoy_number', ''));
                $convoyValidated = $request->boolean('convoy_validated');

                if (empty($convoyNumber) || !$convoyValidated) {
                    $folio = $order->folio ?? $order->id;
                    return back()->with('error', "Validación de Convoy requerida: La orden [{$folio}] tiene consignado SADER y requiere ingresar el número de convoy y confirmación de custodia.");
                }
            }

            // Mark order as closed
            if (!in_array($order->status, ['cancelled', 'closed'])) {
                $order->update(['status' => 'closed']);
            }

            $notes = $log->notes;
            if ($isSader && !empty($request->convoy_number)) {
                $convoyNote = "[CONVOY SADER: {$request->convoy_number} - Orden: {$order->folio}]";
                $notes = $notes ? ($notes . " | " . $convoyNote) : $convoyNote;
            }

            // Check if there are any remaining active orders for this access log
            $remainingActiveOrders = $log->shipmentOrders()
                ->where('shipment_orders.id', '!=', $order->id)
                ->whereNotIn('shipment_orders.status', ['cancelled', 'closed'])
                ->exists();

            if (!$remainingActiveOrders) {
                // All orders for this operator have completed and exited
                $log->update([
                    'exit_at' => Carbon::parse($request->exit_at),
                    'status'  => 'completed',
                    'notes'   => $notes,
                ]);
            } else {
                // Operator stays in plant for their remaining pending orders
                $log->update([
                    'notes' => $notes,
                ]);
            }

            return back()->with('success', "Salida de la orden {$order->folio} registrada correctamente.");
        }

        // Full Operator Exit (all linked orders or no orders)
        $activeOrders = $log->shipmentOrders()->whereNotIn('shipment_orders.status', ['cancelled', 'closed'])->get();

        $hasSader = false;
        $saderFolios = [];
        $uncompleted = [];

        foreach ($activeOrders as $order) {
            $consignedTo = strtoupper(trim($order->consigned_to ?? ''));
            $clientName  = strtoupper(trim($order->client?->business_name ?? $order->client?->name ?? $order->client_name ?? ''));
            $destination = strtoupper(trim($order->destination ?? ''));

            if (strpos($consignedTo, 'SADER') !== false || strpos($clientName, 'SADER') !== false || strpos($destination, 'SADER') !== false) {
                $hasSader = true;
                $saderFolios[] = $order->folio ?? $order->id;
            }

            if (!$this->isOrderCompleted($order)) {
                $uncompleted[] = $order->folio ?? $order->id;
            }
        }

        if ($hasSader) {
            $convoyNumber = trim($request->input('convoy_number', ''));
            $convoyValidated = $request->boolean('convoy_validated');

            if (empty($convoyNumber) || !$convoyValidated) {
                $foliosStr = implode(', ', $saderFolios);
                return back()->with('error', "Validación de Convoy requerida: La(s) orden(es) [{$foliosStr}] tienen consignado SADER y requieren ingresar el número de convoy y confirmación.");
            }
        }

        if (!empty($uncompleted)) {
            $folios = implode(', ', $uncompleted);
            return back()->with('error', "No se puede dar salida: La(s) orden(es) [{$folios}] no han sido completadas en báscula.");
        }

        $notes = $log->notes;
        if ($hasSader && !empty($request->convoy_number)) {
            $convoyNote = "[CONVOY SADER: {$request->convoy_number}]";
            $notes = $notes ? ($notes . " | " . $convoyNote) : $convoyNote;
        }

        $log->update([
            'exit_at' => Carbon::parse($request->exit_at),
            'status'  => 'completed',
            'notes'   => $notes,
        ]);

        // Auto-close active ShipmentOrders linked via pivot
        $linkedOrderIds = $activeOrders->pluck('id')->toArray();
        if (!empty($linkedOrderIds)) {
            ShipmentOrder::whereIn('id', $linkedOrderIds)
                ->whereNotIn('status', ['cancelled', 'closed'])
                ->update(['status' => 'closed']);
        }

        return back()->with('success', 'Salida registrada correctamente.');
    }

    /**
     * Register Bulk Exit (with date, time, and convoy info)
     */
    public function bulkExit(Request $request)
    {
        $request->validate([
            'items'            => 'nullable|array',
            'items.*.log_id'   => 'required_with:items|integer',
            'items.*.order_id' => 'nullable|string',
            'log_ids'          => 'nullable|array',
            'log_ids.*'        => 'integer',
            'exit_at'          => 'required|date',
            'convoy_number'    => 'nullable|string',
            'convoy_validated' => 'nullable|boolean',
        ]);

        $exitAt = Carbon::parse($request->exit_at);
        $convoyNumber = trim($request->input('convoy_number', ''));
        $convoyValidated = $request->boolean('convoy_validated');

        // Build normalized items list: [ ['log_id' => ..., 'order_id' => ...], ... ]
        $items = [];
        if ($request->has('items') && is_array($request->items)) {
            $items = $request->items;
        } elseif ($request->has('log_ids') && is_array($request->log_ids)) {
            foreach ($request->log_ids as $lid) {
                $items[] = ['log_id' => $lid, 'order_id' => null];
            }
        }

        if (empty($items)) {
            return back()->with('error', 'No se enviaron registros para dar salida.');
        }

        // Step 1: Validation pass
        foreach ($items as $item) {
            $log = AccessLog::with(['shipmentOrders.weight_ticket', 'shipmentOrders.loadingOrders.weight_ticket', 'shipmentOrders.client', 'subject'])
                ->whereNull('exit_at')
                ->find($item['log_id']);

            if (!$log) continue;

            $targetOrders = collect();
            if (!empty($item['order_id'])) {
                $order = ShipmentOrder::with(['client', 'weight_ticket', 'loadingOrders.weight_ticket'])->find($item['order_id']);
                if ($order) {
                    $targetOrders->push($order);
                }
            } else {
                $targetOrders = $log->shipmentOrders->whereNotIn('status', ['cancelled', 'closed']);
            }

            if ($targetOrders->count() === 0) {
                $opName = $log->subject?->operator_name ?? $log->subject?->name ?? 'Operador';
                return back()->with('error', "No se puede dar salida a {$opName}: No cuenta con órdenes de embarque escaneadas.");
            }

            foreach ($targetOrders as $ord) {
                $consignedTo = strtoupper(trim($ord->consigned_to ?? ''));
                $clientName  = strtoupper(trim($ord->client?->business_name ?? $ord->client?->name ?? $ord->client_name ?? ''));
                $destination = strtoupper(trim($ord->destination ?? ''));
                $isSader     = (strpos($consignedTo, 'SADER') !== false) ||
                               (strpos($clientName, 'SADER') !== false) ||
                               (strpos($destination, 'SADER') !== false);

                if (!$this->isOrderCompleted($ord)) {
                    $opName = $log->subject?->operator_name ?? $log->subject?->name ?? 'Operador';
                    $folio  = $ord->folio ?? $ord->id;
                    return back()->with('error', "No se puede dar salida a {$opName}: La orden [{$folio}] no ha completado el pesaje/destare en báscula.");
                }

                if ($isSader && (empty($convoyNumber) || !$convoyValidated)) {
                    $opName = $log->subject?->operator_name ?? $log->subject?->name ?? 'Operador';
                    return back()->with('error', "Validación de Convoy requerida para {$opName}: Contiene órdenes SADER y requiere número de convoy y confirmación de custodia.");
                }
            }
        }

        // Step 2: Execution pass
        $processedCount = 0;
        foreach ($items as $item) {
            $log = AccessLog::find($item['log_id']);
            if (!$log || ($log->exit_at && $log->status === 'completed')) continue;

            if (!empty($item['order_id'])) {
                $order = ShipmentOrder::find($item['order_id']);
                if ($order && !in_array($order->status, ['cancelled', 'closed'])) {
                    $order->update(['status' => 'closed']);
                    $processedCount++;
                }

                // Check if log has remaining active orders
                $remaining = $log->shipmentOrders()
                    ->where('shipment_orders.id', '!=', $item['order_id'])
                    ->whereNotIn('shipment_orders.status', ['cancelled', 'closed'])
                    ->exists();

                if (!$remaining) {
                    $notes = $log->notes;
                    if (!empty($convoyNumber)) {
                        $convoyNote = "[CONVOY SADER: {$convoyNumber}]";
                        $notes = $notes ? ($notes . " | " . $convoyNote) : $convoyNote;
                    }
                    $log->update([
                        'exit_at' => $exitAt,
                        'status'  => 'completed',
                        'notes'   => $notes,
                    ]);
                }
            } else {
                // Full log exit
                $activeOrders = $log->shipmentOrders()->whereNotIn('shipment_orders.status', ['cancelled', 'closed'])->get();
                foreach ($activeOrders as $ord) {
                    $ord->update(['status' => 'closed']);
                    $processedCount++;
                }

                $notes = $log->notes;
                if (!empty($convoyNumber)) {
                    $convoyNote = "[CONVOY SADER: {$convoyNumber}]";
                    $notes = $notes ? ($notes . " | " . $convoyNote) : $convoyNote;
                }

                $log->update([
                    'exit_at' => $exitAt,
                    'status'  => 'completed',
                    'notes'   => $notes,
                ]);
                $processedCount++;
            }
        }

        return back()->with('success', "Salida registrada exitosamente para {$processedCount} elemento(s).");
    }

    public function vetoIndex(Request $request)
    {
        // 1. Fetch full list of operators (ExitOperator with clients and veto details)
        $operatorsQuery = ExitOperator::with(['clients', 'vetoedByUser']);

        $isQr = false;
        if ($request->filled('operator_search')) {
            $rawTerm = trim($request->operator_search);
            $cleanId = null;
            $normalized = str_replace(['?', "'", '-', '|'], '_', strtoupper($rawTerm));

            if (preg_match('/OP[_\-\s]*EXIT[_\-\s]*(\d+)/i', $normalized, $matches)) {
                $cleanId = (int) $matches[1];
                $isQr = true;
            } elseif (preg_match('/^OP[_\-\s]*(\d+)/i', $normalized, $matches)) {
                $cleanId = (int) $matches[1];
                $isQr = true;
            } elseif (str_starts_with($rawTerm, '#') && is_numeric(ltrim($rawTerm, '#'))) {
                $cleanId = (int) ltrim($rawTerm, '#');
                $isQr = true;
            } elseif ($request->boolean('is_qr') && is_numeric($rawTerm)) {
                $cleanId = (int) $rawTerm;
                $isQr = true;
            } elseif (is_numeric($rawTerm)) {
                $cleanId = (int) $rawTerm;
            }

            if ($isQr && $cleanId !== null && $cleanId > 0) {
                // When scanned by QR (or #ID), show ONLY the exact operator!
                $operatorsQuery->where('id', $cleanId);
            } elseif ($cleanId !== null && is_numeric($rawTerm) && strlen($rawTerm) <= 6) {
                // If numeric ID matches an existing operator exactly, show ONLY that exact operator
                $existsExact = ExitOperator::where('id', $cleanId)->exists();
                if ($existsExact) {
                    $operatorsQuery->where('id', $cleanId);
                } else {
                    $operatorsQuery->where(function ($q) use ($rawTerm) {
                        $q->where('tractor_plate', 'like', "%{$rawTerm}%")
                          ->orWhere('trailer_plate', 'like', "%{$rawTerm}%")
                          ->orWhere('economic_number', 'like', "%{$rawTerm}%");
                    });
                }
            } else {
                $operatorsQuery->where(function ($q) use ($rawTerm) {
                    $q->where('name', 'like', "%{$rawTerm}%")
                      ->orWhere('transport_line', 'like', "%{$rawTerm}%")
                      ->orWhere('real_transport_line', 'like', "%{$rawTerm}%")
                      ->orWhere('tractor_plate', 'like', "%{$rawTerm}%")
                      ->orWhere('trailer_plate', 'like', "%{$rawTerm}%")
                      ->orWhere('license', 'like', "%{$rawTerm}%")
                      ->orWhere('economic_number', 'like', "%{$rawTerm}%")
                      ->orWhereHas('clients', function ($cq) use ($rawTerm) {
                          $cq->where('business_name', 'like', "%{$rawTerm}%")
                             ->orWhere('rfc', 'like', "%{$rawTerm}%");
                      });
                });
            }
        }

        if (!$isQr && $request->filled('operator_status') && in_array($request->operator_status, ['active', 'vetoed'])) {
            $operatorsQuery->where('status', $request->operator_status);
        }

        $allOperators = $operatorsQuery->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'operator_page')
            ->withQueryString();

        $allOperators->getCollection()->transform(fn($op) => $this->formatExitOperator($op));

        // 2. Fetch currently vetoed operators (ExitOperator and VesselOperator)
        $vetoedExitOperators = ExitOperator::with(['vetoedByUser', 'clients'])
            ->where('status', 'vetoed')
            ->orderBy('vetoed_at', 'desc')
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(fn($op) => $this->formatExitOperator($op));

        $vetoedVesselOperators = VesselOperator::with('vetoedByUser')
            ->where('status', 'vetoed')
            ->orderBy('vetoed_at', 'desc')
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(fn($vo) => $this->formatVesselOperator($vo));

        $allVetoed = $vetoedExitOperators->concat($vetoedVesselOperators)->values();

        // 3. Query history logs with filters
        $historyQuery = OperatorVetoLog::with('user')->orderBy('created_at', 'desc');

        if ($request->filled('action') && in_array($request->action, ['vetoed', 'unvetoed'])) {
            $historyQuery->where('action', $request->action);
        }

        if ($request->filled('history_search')) {
            $term = trim($request->history_search);
            $historyQuery->where(function ($q) use ($term) {
                $q->where('operator_name', 'like', "%{$term}%")
                  ->orWhere('tractor_plate', 'like', "%{$term}%")
                  ->orWhere('trailer_plate', 'like', "%{$term}%")
                  ->orWhere('transport_line', 'like', "%{$term}%")
                  ->orWhere('economic_number', 'like', "%{$term}%")
                  ->orWhere('license', 'like', "%{$term}%")
                  ->orWhere('reason', 'like', "%{$term}%")
                  ->orWhereHas('user', function ($uq) use ($term) {
                      $uq->where('name', 'like', "%{$term}%");
                  });
            });
        }

        if ($request->filled('date_from')) {
            $historyQuery->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $historyQuery->whereDate('created_at', '<=', $request->date_to);
        }

        $historyLogs = $historyQuery->paginate(15)->withQueryString();

        // 4. Stats for dashboard counters
        $stats = [
            'total_operators_count' => ExitOperator::count(),
            'active_vetoed_count'   => $allVetoed->count(),
            'total_history_count'   => OperatorVetoLog::count(),
            'total_vetoes'          => OperatorVetoLog::where('action', 'vetoed')->count(),
            'total_unvetoes'        => OperatorVetoLog::where('action', 'unvetoed')->count(),
        ];

        return Inertia::render('Surveillance/VetoOperator', [
            'all_operators'    => $allOperators,
            'vetoed_operators' => $allVetoed,
            'history_logs'     => $historyLogs,
            'stats'            => $stats,
            'filters'          => [
                'tab'              => $request->tab ?? 'operators_list',
                'action'           => $request->action ?? 'all',
                'history_search'   => $request->history_search ?? '',
                'date_from'        => $request->date_from ?? '',
                'date_to'          => $request->date_to ?? '',
                'operator_search'  => $request->operator_search ?? '',
                'operator_status'  => $request->operator_status ?? 'all',
            ],
        ]);
    }


    /**
     * Reporte Imprimible de Operadores Vetados (Padrón Oficial y Auditoría)
     */
    public function vetoReport(Request $request)
    {
        $search = trim($request->input('search', ''));
        $dateFrom = $request->input('date_from', '');
        $dateTo = $request->input('date_to', '');

        // 1. Fetch all currently vetoed operators
        $vetoedExitOperators = ExitOperator::with('vetoedByUser')
            ->where('status', 'vetoed')
            ->orderBy('vetoed_at', 'desc')
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(fn($op) => $this->formatExitOperator($op));

        $vetoedVesselOperators = VesselOperator::with('vetoedByUser')
            ->where('status', 'vetoed')
            ->orderBy('vetoed_at', 'desc')
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(fn($vo) => $this->formatVesselOperator($vo));

        $allVetoed = $vetoedExitOperators->concat($vetoedVesselOperators)->values();

        // Optional search filter
        if (!empty($search)) {
            $q = mb_strtolower($search, 'UTF-8');
            $allVetoed = $allVetoed->filter(function ($op) use ($q) {
                return str_contains(mb_strtolower($op['name'] ?? '', 'UTF-8'), $q) ||
                       str_contains(mb_strtolower($op['tractor_plate'] ?? '', 'UTF-8'), $q) ||
                       str_contains(mb_strtolower($op['trailer_plate'] ?? '', 'UTF-8'), $q) ||
                       str_contains(mb_strtolower($op['transport_line'] ?? '', 'UTF-8'), $q) ||
                       str_contains(mb_strtolower($op['economic_number'] ?? '', 'UTF-8'), $q) ||
                       str_contains(mb_strtolower($op['license'] ?? '', 'UTF-8'), $q) ||
                       str_contains(mb_strtolower($op['veto_reason'] ?? '', 'UTF-8'), $q) ||
                       str_contains((string)($op['id'] ?? ''), $q);
            })->values();
        }

        // Optional date filters
        if (!empty($dateFrom)) {
            $allVetoed = $allVetoed->filter(function ($op) use ($dateFrom) {
                return !empty($op['vetoed_at']) && Carbon::parse($op['vetoed_at'])->toDateString() >= $dateFrom;
            })->values();
        }

        if (!empty($dateTo)) {
            $allVetoed = $allVetoed->filter(function ($op) use ($dateTo) {
                return !empty($op['vetoed_at']) && Carbon::parse($op['vetoed_at'])->toDateString() <= $dateTo;
            })->values();
        }

        return Inertia::render('Surveillance/VetoReport', [
            'operators'    => $allVetoed,
            'filters'      => [
                'search'    => $search,
                'date_from' => $dateFrom,
                'date_to'   => $dateTo,
            ],
            'auto_print'   => $request->boolean('print'),
            'generated_at' => Carbon::now()->format('d/m/Y H:i'),
            'supervisor'   => 'C. José Alfredo Fernández Jiadan',
            'position'     => 'Jefe de Vigilancia Física',
            'company'      => 'Pro-Agroindustria, S.A. de C.V.',
        ]);
    }

    public function searchOperators(Request $request)
    {
        $queryText = trim($request->input('q', ''));
        if (empty($queryText)) {
            return response()->json([]);
        }

        // If explicitly searching "vetado" or "vetados", return vetoed operators
        if (in_array(mb_strtolower($queryText, 'UTF-8'), ['vetado', 'vetados', 'vetar'])) {
            $vetoedExit = ExitOperator::with(['vetoedByUser', 'unvetoedByUser'])
                ->where('status', 'vetoed')
                ->orderBy('updated_at', 'desc')
                ->limit(20)
                ->get()
                ->map(fn($op) => $this->formatExitOperator($op));

            $vetoedVessel = VesselOperator::with(['vetoedByUser', 'unvetoedByUser'])
                ->where('status', 'vetoed')
                ->orderBy('updated_at', 'desc')
                ->limit(20)
                ->get()
                ->map(fn($vo) => $this->formatVesselOperator($vo));

            $combined = $vetoedExit->concat($vetoedVessel)->values();
            if ($combined->isNotEmpty()) {
                return response()->json($combined);
            }
        }

        // Check if QR format or numeric ID (e.g. OP_EXIT 12, OP-EXIT 12, OP 12, 12)
        $cleanId = null;
        $normalized = str_replace(['?', "'", '-', '|'], '_', strtoupper($queryText));
        if (preg_match('/^OP[_\-\s]?EXIT[_\-\s]*(\d+)/i', $normalized, $matches)) {
            $cleanId = (int) $matches[1];
        } elseif (preg_match('/^OP[_\-\s]*(\d+)/i', $normalized, $matches)) {
            $cleanId = (int) $matches[1];
        } elseif (is_numeric($queryText)) {
            $cleanId = (int) $queryText;
        }

        if ($cleanId !== null && $cleanId > 0) {
            $exactOperator = ExitOperator::with(['vetoedByUser', 'unvetoedByUser'])->find($cleanId);
            if ($exactOperator) {
                return response()->json([$this->formatExitOperator($exactOperator)]);
            }
        }

        // Search in ExitOperator by fields (both active and vetoed)
        $operators = ExitOperator::with(['vetoedByUser', 'unvetoedByUser'])
            ->where(function ($q) use ($queryText, $cleanId) {
                if ($cleanId !== null && $cleanId > 0) {
                    $q->orWhere('id', $cleanId);
                }
                $q->orWhere('name', 'like', "%{$queryText}%")
                  ->orWhere('tractor_plate', 'like', "%{$queryText}%")
                  ->orWhere('trailer_plate', 'like', "%{$queryText}%")
                  ->orWhere('economic_number', 'like', "%{$queryText}%")
                  ->orWhere('license', 'like', "%{$queryText}%")
                  ->orWhere('transport_line', 'like', "%{$queryText}%")
                  ->orWhere('real_transport_line', 'like', "%{$queryText}%");
            })
            ->orderByRaw("CASE WHEN name = ? THEN 0 WHEN status = 'vetoed' THEN 1 ELSE 2 END", [$queryText])
            ->orderBy('updated_at', 'desc')
            ->limit(10)
            ->get();

        if ($operators->isNotEmpty()) {
            return response()->json($operators->map(fn($op) => $this->formatExitOperator($op)));
        }

        // Fallback to VesselOperator
        if ($cleanId !== null && $cleanId > 0) {
            $vesselExact = VesselOperator::with(['vetoedByUser', 'unvetoedByUser'])->find($cleanId);
            if ($vesselExact) {
                return response()->json([$this->formatVesselOperator($vesselExact)]);
            }
        }

        $vesselOps = VesselOperator::with(['vetoedByUser', 'unvetoedByUser'])
            ->where(function ($q) use ($queryText) {
                $q->where('operator_name', 'like', "%{$queryText}%")
                  ->orWhere('tractor_plate', 'like', "%{$queryText}%")
                  ->orWhere('trailer_plate', 'like', "%{$queryText}%")
                  ->orWhere('license', 'like', "%{$queryText}%")
                  ->orWhere('economic_number', 'like', "%{$queryText}%");
            })
            ->orderByRaw("CASE WHEN status = 'vetoed' THEN 0 ELSE 1 END")
            ->orderBy('updated_at', 'desc')
            ->limit(10)
            ->get();

        if ($vesselOps->isNotEmpty()) {
            return response()->json($vesselOps->map(fn($vo) => $this->formatVesselOperator($vo)));
        }

        return response()->json([]);
    }

    private function formatExitOperator($op)
    {
        return [
            'id'                  => $op->id,
            'type'                => 'exit',
            'name'                => $op->name,
            'license'             => $op->license ?? '',
            'transport_line'      => $op->transport_line ?? '',
            'real_transport_line' => $op->real_transport_line ?? '',
            'economic_number'     => $op->economic_number ?? '',
            'unit_type'           => $op->unit_type ?? '',
            'brand_model'         => $op->brand_model ?? '',
            'tractor_plate'       => $op->tractor_plate ?? '',
            'trailer_plate'       => $op->trailer_plate ?? '',
            'policy'              => $op->policy ?? '',
            'validity'            => $op->validity ? (is_string($op->validity) ? $op->validity : $op->validity->format('Y-m-d')) : '',
            'status'              => $op->status ?? 'active',
            'clients'             => $op->relationLoaded('clients') && $op->clients
                ? $op->clients->map(fn($c) => ['id' => $c->id, 'business_name' => $c->business_name])->values()->all()
                : ($op->clients ? $op->clients->map(fn($c) => ['id' => $c->id, 'business_name' => $c->business_name])->values()->all() : []),
            'veto_reason'         => $op->veto_reason ?? '',

            'vetoed_at'           => $op->vetoed_at ? Carbon::parse($op->vetoed_at)->format('Y-m-d H:i:s') : null,
            'vetoed_by_name'      => $op->vetoedByUser?->name ?? null,
            'unveto_reason'       => $op->unveto_reason ?? '',
            'unvetoed_at'         => $op->unvetoed_at ? Carbon::parse($op->unvetoed_at)->format('Y-m-d H:i:s') : null,
            'unvetoed_by_name'    => $op->unvetoedByUser?->name ?? null,
        ];
    }

    private function formatVesselOperator($vo)
    {
        return [
            'id'                  => $vo->id,
            'type'                => 'vessel',
            'name'                => $vo->operator_name ?? $vo->name ?? '',
            'license'             => $vo->license ?? '',
            'transport_line'      => $vo->transporter_line ?? $vo->transport_line ?? '',
            'real_transport_line' => $vo->real_transporter_line ?? $vo->real_transport_line ?? '',
            'economic_number'     => $vo->economic_number ?? '',
            'unit_type'           => $vo->unit_type ?? '',
            'brand_model'         => $vo->brand_model ?? '',
            'tractor_plate'       => $vo->tractor_plate ?? '',
            'trailer_plate'       => $vo->trailer_plate ?? '',
            'policy'              => $vo->policy ?? '',
            'validity'            => $vo->validity ? (is_string($vo->validity) ? $vo->validity : $vo->validity->format('Y-m-d')) : '',
            'status'              => $vo->status ?? 'active',
            'veto_reason'         => $vo->veto_reason ?? '',
            'vetoed_at'           => $vo->vetoed_at ? Carbon::parse($vo->vetoed_at)->format('Y-m-d H:i:s') : null,
            'vetoed_by_name'      => $vo->vetoedByUser?->name ?? null,
            'unveto_reason'       => $vo->unveto_reason ?? '',
            'unvetoed_at'         => $vo->unvetoed_at ? Carbon::parse($vo->unvetoed_at)->format('Y-m-d H:i:s') : null,
            'unvetoed_by_name'    => $vo->unvetoedByUser?->name ?? null,
        ];
    }

    public function vetoOperator(Request $request, $id)
    {
        $request->validate([
            'reason' => 'nullable|string|max:1000',
            'type'   => 'nullable|string|in:exit,vessel',
        ]);

        $reason = trim($request->input('reason', '')) ?: 'Veto administrativo';
        $userId = auth()->id();
        $now = Carbon::now();

        $operator = null;
        $type = $request->input('type');

        if ($type === 'vessel') {
            $operator = VesselOperator::find($id);
        } elseif ($type === 'exit') {
            $operator = ExitOperator::find($id);
        } else {
            $operator = ExitOperator::find($id) ?: VesselOperator::find($id);
        }

        if (!$operator) {
            return back()->with('error', 'Operador no encontrado.');
        }

        $opName = $operator->name ?? $operator->operator_name ?? 'Operador';

        $operator->status = 'vetoed';
        $operator->veto_reason = $reason;
        $operator->vetoed_at = $now;
        $operator->vetoed_by = $userId;
        $operator->save();

        OperatorVetoLog::create([
            'operator_id'     => $operator->id,
            'operator_type'   => get_class($operator),
            'operator_name'   => $opName,
            'license'         => $operator->license ?? null,
            'tractor_plate'   => $operator->tractor_plate ?? null,
            'trailer_plate'   => $operator->trailer_plate ?? null,
            'transport_line'  => $operator->transport_line ?? $operator->transporter_line ?? null,
            'economic_number' => $operator->economic_number ?? null,
            'action'          => 'vetoed',
            'reason'          => $reason,
            'user_id'         => $userId,
            'created_at'      => $now,
        ]);

        return back()->with('success', "El operador {$opName} ha sido VETADO exitosamente.");
    }

    public function unvetoOperator(Request $request, $id)
    {
        $request->validate([
            'reason' => 'nullable|string|max:1000',
            'type'   => 'nullable|string|in:exit,vessel',
        ]);

        $reason = trim($request->input('reason', '')) ?: 'Retiro de veto autorizado';
        $userId = auth()->id();
        $now = Carbon::now();

        $operator = null;
        $type = $request->input('type');

        if ($type === 'vessel') {
            $operator = VesselOperator::find($id);
        } elseif ($type === 'exit') {
            $operator = ExitOperator::find($id);
        } else {
            $operator = ExitOperator::find($id) ?: VesselOperator::find($id);
        }

        if (!$operator) {
            return back()->with('error', 'Operador no encontrado.');
        }

        $opName = $operator->name ?? $operator->operator_name ?? 'Operador';

        $operator->status = 'active';
        $operator->unveto_reason = $reason;
        $operator->unvetoed_at = $now;
        $operator->unvetoed_by = $userId;
        $operator->save();

        OperatorVetoLog::create([
            'operator_id'     => $operator->id,
            'operator_type'   => get_class($operator),
            'operator_name'   => $opName,
            'license'         => $operator->license ?? null,
            'tractor_plate'   => $operator->tractor_plate ?? null,
            'trailer_plate'   => $operator->trailer_plate ?? null,
            'transport_line'  => $operator->transport_line ?? $operator->transporter_line ?? null,
            'economic_number' => $operator->economic_number ?? null,
            'action'          => 'unvetoed',
            'reason'          => $reason,
            'user_id'         => $userId,
            'created_at'      => $now,
        ]);

        return back()->with('success', "Se ha retirado el veto al operador {$opName} exitosamente. Su estatus ahora es ACTIVO.");
    }

    /**
     * API to scan / search a ShipmentOrder by Folio or QR,
     * detect the assigned operator and check status for entry.
     */
    public function scanOrder(Request $request)
    {
        $raw = trim($request->input('code') ?? $request->input('folio') ?? $request->input('query') ?? '');
        if (empty($raw)) {
            return response()->json(['error' => 'Por favor ingrese o escanee un folio o código de orden.'], 422);
        }

        $code = preg_replace('/^QR\s*[:#-]?\s*/i', '', $raw);
        $code = str_replace(["'", "’", "´", "`", "—", "–"], "-", $code);

        // Find ShipmentOrder: búsqueda estrictamente exacta por folio completo o ID
        $order = ShipmentOrder::where('folio', $code)
            ->orWhere('folio', strtoupper($code))
            ->orWhere('id', $code)
            ->with([
                'client',
                'items.product',
                'origin',
                'loadingOrders.exit_operator',
                'loadingOrders.vessel_operator',
                'loadingOrders.weight_ticket',
                'weight_ticket',
            ])
            ->first();

        // Si no se encontró por coincidencia exacta y parece folio de Amoniaco (o búsqueda parcial AMO), buscar con LIKE
        if (!$order && (str_contains(strtoupper($code), 'AMO') || preg_match('/^\d+$/', $code))) {
            $order = ShipmentOrder::where('folio', 'like', "%{$code}%")
                ->where(function ($q) {
                    $q->where('folio', 'like', 'PA%-AMO-%')
                      ->orWhere('product', 'like', '%AMON%')
                      ->orWhere('product', 'like', '%SERVICIO DE CARGA%');
                })
                ->with([
                    'client',
                    'items.product',
                    'origin',
                    'loadingOrders.exit_operator',
                    'loadingOrders.vessel_operator',
                    'loadingOrders.weight_ticket',
                    'weight_ticket',
                ])
                ->latest('id')
                ->first();
        }

        if (!$order) {
            return response()->json(['error' => "No se encontró ninguna orden de embarque con el folio '{$raw}'. Ingrese el folio completo de la orden (ej. PA2026-0031) o escanee el código QR."], 404);
        }

        $isAmmonia = $this->isAmmoniaOrder($order);

        // Validate that order is NOT cancelled
        if ($order->status === 'cancelled') {
            return response()->json([
                'error' => "La orden de embarque '{$order->folio}' se encuentra CANCELADA y no puede utilizarse para registrar entrada.",
            ], 422);
        }

        // Validate that order is NOT already completed/destarada/closed
        if ($this->isOrderCompleted($order) || in_array($order->status, ['completed', 'closed']) || ($order->destare_status ?? '') === 'completed') {
            return response()->json([
                'error' => "La orden de embarque '{$order->folio}' ya fue DESTARADA / COMPLETADA y no se permite volver a escanearla para registrar entrada.",
            ], 422);
        }

        // Validate that order is NOT already inside plant
        $existingInPlantLog = AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->whereHas('shipmentOrders', function ($q) use ($order) {
                $q->where('shipment_orders.id', $order->id);
            })
            ->first();

        if ($existingInPlantLog) {
            $entryTime = $existingInPlantLog->entry_at ? Carbon::parse($existingInPlantLog->entry_at)->format('H:i d/m/Y') : 'recientemente';
            return response()->json([
                'error' => "La orden de embarque '{$order->folio}' ya se encuentra registrada dentro de planta (Entrada registrada a las {$entryTime}). No se permite duplicar la entrada.",
            ], 422);
        }

        // Determine Operator
        $subject = null;
        $type = 'App\Models\ExitOperator';

        // 1. Check loading orders for exit_operator
        if ($order->relationLoaded('loadingOrders')) {
            foreach ($order->loadingOrders as $lo) {
                if ($lo->exit_operator) {
                    $subject = $lo->exit_operator;
                    break;
                }
                if ($lo->vessel_operator) {
                    $vName = $lo->vessel_operator->operator_name ?? 'Operador de Muelle';
                    return response()->json([
                        'error' => "La orden {$order->folio} está asignada a un operador de muelle ({$vName}). En Vigilancia solo se permite dar entrada a órdenes con operadores de salida."
                    ], 422);
                }
            }
        }

        // 2. Try match by name on ExitOperator
        if (!$subject && !empty($order->operator_name)) {
            $subject = ExitOperator::where('name', $order->operator_name)->first();
        }

        // 3. Try match by tractor_plate on ExitOperator
        if (!$subject && !empty($order->tractor_plate)) {
            $subject = ExitOperator::where('tractor_plate', $order->tractor_plate)->first();
        }

        // 4. If not found and operator_name is present, find or create ExitOperator
        if (!$subject && !empty($order->operator_name)) {
            $subject = ExitOperator::firstOrCreate(
                ['name' => $order->operator_name],
                [
                    'tractor_plate'   => $order->tractor_plate ?? 'S/P',
                    'trailer_plate'   => $order->trailer_plate ?? 'S/P',
                    'economic_number' => $order->economic_number ?? $order->unit_number ?? 'S/N',
                    'transport_line'  => $order->transport_company ?? $order->transporter_line ?? 'N/A',
                    'license'         => $order->license_number ?? 'N/A',
                    'status'          => 'active',
                ]
            );
        }

        // 5. Fallback exclusivo para Amoniaco si aún no hay operador asignado, para que nunca se bloquee el escaneo
        if (!$subject && $isAmmonia) {
            $fallbackName = !empty($order->operator_name)
                ? $order->operator_name
                : (!empty($order->tractor_plate) ? "OPERADOR AMONIACO ({$order->tractor_plate})" : "OPERADOR AMONIACO {$order->folio}");

            $subject = ExitOperator::firstOrCreate(
                ['name' => $fallbackName],
                [
                    'tractor_plate'   => $order->tractor_plate ?? 'S/P',
                    'trailer_plate'   => $order->trailer_plate ?? 'S/P',
                    'economic_number' => $order->economic_number ?? $order->unit_number ?? 'S/N',
                    'transport_line'  => $order->transport_company ?? $order->transporter_line ?? 'N/A',
                    'license'         => $order->license_number ?? 'N/A',
                    'status'          => 'active',
                ]
            );
        }

        if (!$subject) {
            return response()->json([
                'error' => "La orden {$order->folio} no tiene un operador asignado en el sistema.",
                'order' => $order
            ], 422);
        }

        // Check if operator is vetoed
        if ($subject->status === 'vetoed') {
            return response()->json([
                'error'   => "EL OPERADOR '{$subject->name}' ASIGNADO A ESTA ORDEN SE ENCUENTRA VETADO.",
                'subject' => $subject,
                'order'   => $order,
            ], 403);
        }

        // Query available orders for operator (excluding the primary scanned order and completed/destaradas)
        $availableOrders = collect($this->queryAvailableOrdersForOperator($subject, $type))
            ->filter(fn($o) => (string)$o['id'] !== (string)$order->id && (string)$o['folio'] !== (string)$order->folio)
            ->values()
            ->all();

        // Check if unit is FULL to automatically link all active orders of this operator (ONLY IF UNIT TYPE CONTAINS FULL)
        $unitTypeRaw = strtoupper(trim((string) ($order->unit_type ?: ($subject->unit_type ?? ''))));
        $isFullUnit = str_contains($unitTypeRaw, 'FULL');

        $ordersToLinkIds = [$order->id];
        $linkedFolios = [$order->folio ?? $order->id];

        if ($isFullUnit && !empty($availableOrders)) {
            foreach ($availableOrders as $availOrder) {
                if (!empty($availOrder['id']) && !in_array($availOrder['id'], $ordersToLinkIds)) {
                    $ordersToLinkIds[] = $availOrder['id'];
                    $linkedFolios[] = $availOrder['folio'] ?? $availOrder['id'];
                }
            }
            $ordersToLinkIds = array_slice($ordersToLinkIds, 0, 3);
            $linkedFolios = array_slice($linkedFolios, 0, 3);
        }

        // Format order details
        $formattedOrder = [
            'id'             => $order->id,
            'folio'          => $order->folio ?? $order->id,
            'status'         => $order->status,
            'destare_status' => $order->destare_status ?? 'pending',
            'client'         => $order->client?->business_name ?? $order->client?->name ?? 'N/A',
            'product'        => $order->items->first()?->product?->name ?? $order->product_text ?? 'N/A',
            'quantity'       => $order->items->sum('quantity') ?: ($order->programmed_tons ?? 0),
            'origin'         => $order->origin?->name ?? 'N/A',
            'operator_name'  => $order->operator_name ?? $subject->name,
            'tractor_plate'  => $order->tractor_plate ?? $subject->tractor_plate,
            'trailer_plate'  => $order->trailer_plate ?? $subject->trailer_plate,
            'economic_number'=> $order->economic_number ?? $order->unit_number ?? $subject->economic_number,
            'transport_line' => $order->transport_company ?? $subject->transport_line,
        ];

        // Delete any existing pending logs for this operator
        AccessLog::where('subject_id', $subject->id)
            ->where('subject_type', $type)
            ->where('status', 'pending')
            ->delete();

        // Check if operator already has an active in_plant log (e.g. from access QR scan or prior order)
        $opName = trim($subject->name ?? '');
        $plate = trim($subject->tractor_plate ?? '');

        $existingOpLog = AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->where(function ($q) use ($subject, $type, $opName, $plate) {
                $q->where(function ($sq) use ($subject, $type) {
                    $sq->where('subject_id', $subject->id)
                       ->where('subject_type', $type);
                });
                if (!empty($opName)) {
                    $q->orWhereHasMorph('subject', [ExitOperator::class], function ($oq) use ($opName, $plate) {
                        $oq->where('name', $opName);
                        if (!empty($plate) && $plate !== 'S/P') {
                            $oq->where('tractor_plate', $plate);
                        }
                    });
                }
            })
            ->latest('id')
            ->first();

        $now = Carbon::now();
        $foliosText = implode(', ', $linkedFolios);

        if ($existingOpLog) {
            $log = $existingOpLog;
            $existingOrderIds = $log->shipmentOrders()->pluck('shipment_orders.id')->toArray();
            $mergedOrderIds = array_slice(array_unique(array_merge($existingOrderIds, $ordersToLinkIds)), 0, 3);
            $log->shipmentOrders()->sync($mergedOrderIds);
            $notes = $log->notes ? ($log->notes . " | Orden(es) vinculada(s): {$foliosText}") : "Entrada registrada con orden(es) {$foliosText}";
            $log->update([
                'entry_at' => $now,
                'notes'    => $notes,
            ]);
        } else {
            // Automatically create in_plant AccessLog with current timestamp
            $log = AccessLog::create([
                'subject_id'       => $subject->id,
                'subject_type'     => $type,
                'status'           => 'in_plant',
                'entry_at'         => $now,
                'checklist_passed' => true,
                'user_id'          => auth()->id(),
                'notes'            => "Entrada registrada mediante escaneo de orden(es) de embarque {$foliosText}",
            ]);

            $log->shipmentOrders()->sync($ordersToLinkIds);
        }

        // Clean up any other empty in-plant logs for this operator so they never appear twice
        AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->where('id', '!=', $log->id)
            ->where(function ($q) use ($subject, $type, $opName, $plate) {
                $q->where(function ($sq) use ($subject, $type) {
                    $sq->where('subject_id', $subject->id)
                       ->where('subject_type', $type);
                });
                if (!empty($opName)) {
                    $q->orWhereHasMorph('subject', [ExitOperator::class], function ($oq) use ($opName, $plate) {
                        $oq->where('name', $opName);
                        if (!empty($plate) && $plate !== 'S/P') {
                            $oq->where('tractor_plate', $plate);
                        }
                    });
                }
            })
            ->whereDoesntHave('shipmentOrders')
            ->delete();

        $successMessage = ($isFullUnit && count($linkedFolios) > 1)
            ? "¡Entrada registrada exitosamente (Unidad FULL)! Se vincularon automáticamente las órdenes {$foliosText} con el operador {$subject->name}."
            : "¡Entrada registrada exitosamente para la orden {$order->folio} con el operador {$subject->name}!";

        return response()->json([
            'success'          => true,
            'message'          => $successMessage,
            'order'            => $formattedOrder,
            'linked_folios'    => $linkedFolios,
            'subject'          => $subject,
            'log'              => $log,
            'entry_at'         => $now->toDateTimeString(),
        ]);
    }

    /**
     * Authorize direct entry for an operator scanned via ShipmentOrder.
     */
    public function authorizeOrderEntry(Request $request)
    {
        $request->validate([
            'order_id'               => 'required|string|exists:shipment_orders,id',
            'additional_order_ids'   => 'nullable|array',
            'additional_order_ids.*' => 'string|exists:shipment_orders,id',
            'notes'                  => 'nullable|string',
        ]);

        $order = ShipmentOrder::with(['weight_ticket', 'loadingOrders.weight_ticket'])->findOrFail($request->order_id);
        $isAmmonia = $this->isAmmoniaOrder($order);

        if ($order->status === 'cancelled') {
            return response()->json(['error' => "La orden de embarque '{$order->folio}' se encuentra cancelada."], 422);
        }

        if ($this->isOrderCompleted($order) || in_array($order->status, ['completed', 'closed']) || ($order->destare_status ?? '') === 'completed') {
            return response()->json(['error' => "La orden de embarque '{$order->folio}' ya fue destarada / completada."], 422);
        }

        // Validate that order is NOT already inside plant (para Amoniaco se permite registrar/confirmar entrada)
        $existingInPlantLog = AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->whereHas('shipmentOrders', function ($q) use ($order) {
                $q->where('shipment_orders.id', $order->id);
            })
            ->first();

        if ($existingInPlantLog) {
            return response()->json(['error' => "La orden de embarque '{$order->folio}' ya se encuentra registrada dentro de planta."], 422);
        }

        // Resolve Operator
        $subject = null;
        $type = 'App\Models\ExitOperator';

        if ($order->relationLoaded('loadingOrders')) {
            foreach ($order->loadingOrders as $lo) {
                if ($lo->exit_operator) {
                    $subject = $lo->exit_operator;
                    break;
                }
                if ($lo->vessel_operator) {
                    return response()->json([
                        'error' => "La orden {$order->folio} está asignada a un operador de muelle. En Vigilancia solo se permite registrar órdenes con operadores de salida."
                    ], 422);
                }
            }
        }

        if (!$subject && !empty($order->operator_name)) {
            $subject = ExitOperator::where('name', $order->operator_name)->first();
        }

        if (!$subject && !empty($order->tractor_plate)) {
            $subject = ExitOperator::where('tractor_plate', $order->tractor_plate)->first();
        }

        if (!$subject && !empty($order->operator_name)) {
            $subject = ExitOperator::firstOrCreate(
                ['name' => $order->operator_name],
                [
                    'tractor_plate'   => $order->tractor_plate ?? 'S/P',
                    'trailer_plate'   => $order->trailer_plate ?? 'S/P',
                    'economic_number' => $order->economic_number ?? $order->unit_number ?? 'S/N',
                    'transport_line'  => $order->transport_company ?? $order->transporter_line ?? 'N/A',
                    'license'         => $order->license_number ?? 'N/A',
                    'status'          => 'active',
                ]
            );
        }

        // Fallback exclusivo para Amoniaco si aún no hay operador asignado
        if (!$subject && $isAmmonia) {
            $fallbackName = !empty($order->operator_name)
                ? $order->operator_name
                : (!empty($order->tractor_plate) ? "OPERADOR AMONIACO ({$order->tractor_plate})" : "OPERADOR AMONIACO {$order->folio}");

            $subject = ExitOperator::firstOrCreate(
                ['name' => $fallbackName],
                [
                    'tractor_plate'   => $order->tractor_plate ?? 'S/P',
                    'trailer_plate'   => $order->trailer_plate ?? 'S/P',
                    'economic_number' => $order->economic_number ?? $order->unit_number ?? 'S/N',
                    'transport_line'  => $order->transport_company ?? $order->transporter_line ?? 'N/A',
                    'license'         => $order->license_number ?? 'N/A',
                    'status'          => 'active',
                ]
            );
        }

        if (!$subject) {
            return response()->json(['error' => 'No se pudo identificar el operador asignado a esta orden.'], 422);
        }

        if ($subject->status === 'vetoed') {
            return response()->json(['error' => "EL OPERADOR '{$subject->name}' SE ENCUENTRA VETADO."], 403);
        }

        // Build list of order IDs (scanned order + any valid selected additional non-completed orders, max 3)
        $additionalOrderIds = $request->input('additional_order_ids', []);
        $validAdditional = [];
        if (!empty($additionalOrderIds)) {
            $addOrders = ShipmentOrder::with(['weight_ticket', 'loadingOrders.weight_ticket'])->whereIn('id', $additionalOrderIds)->get();
            foreach ($addOrders as $addO) {
                if ($addO->id !== $order->id && $addO->status !== 'cancelled' && !$this->isOrderCompleted($addO) && !in_array($addO->status, ['completed', 'closed']) && ($addO->destare_status ?? '') !== 'completed') {
                    $validAdditional[] = $addO->id;
                }
            }
        }
        $orderIds = array_values(array_unique(array_merge([$order->id], $validAdditional)));
        $orderIds = array_slice($orderIds, 0, 3);

        // Delete any existing pending logs for this operator
        AccessLog::where('subject_id', $subject->id)
            ->where('subject_type', $type)
            ->where('status', 'pending')
            ->delete();

        // Check if operator already has an active in_plant log (e.g. from access QR scan or prior order)
        $opName = trim($subject->name ?? '');
        $plate = trim($subject->tractor_plate ?? '');

        $existingOpLog = AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->where(function ($q) use ($subject, $type, $opName, $plate) {
                $q->where(function ($sq) use ($subject, $type) {
                    $sq->where('subject_id', $subject->id)
                       ->where('subject_type', $type);
                });
                if (!empty($opName)) {
                    $q->orWhereHasMorph('subject', [ExitOperator::class], function ($oq) use ($opName, $plate) {
                        $oq->where('name', $opName);
                        if (!empty($plate) && $plate !== 'S/P') {
                            $oq->where('tractor_plate', $plate);
                        }
                    });
                }
            })
            ->latest('id')
            ->first();

        $now = Carbon::now();

        if ($existingOpLog) {
            $log = $existingOpLog;
            $existingOrderIds = $log->shipmentOrders()->pluck('shipment_orders.id')->toArray();
            $mergedOrderIds = array_slice(array_unique(array_merge($existingOrderIds, $orderIds)), 0, 3);
            $log->shipmentOrders()->sync($mergedOrderIds);
            $notes = $request->notes ?? ($log->notes ? ($log->notes . " | Orden vinculada: {$order->folio}") : "Entrada con orden {$order->folio}");
            $log->update([
                'entry_at' => $now,
                'notes'    => $notes,
            ]);
        } else {
            // Create new in_plant AccessLog directly with entry timestamp NOW
            $log = AccessLog::create([
                'subject_id'       => $subject->id,
                'subject_type'     => $type,
                'status'           => 'in_plant',
                'entry_at'         => $now,
                'checklist_passed' => true,
                'user_id'          => auth()->id(),
                'notes'            => $request->notes ?? "Entrada registrada mediante orden de embarque {$order->folio}",
            ]);

            $log->shipmentOrders()->sync($orderIds);
        }

        // Clean up any other empty in-plant logs for this operator so they never appear twice
        AccessLog::where('status', 'in_plant')
            ->whereNull('exit_at')
            ->where('id', '!=', $log->id)
            ->where(function ($q) use ($subject, $type, $opName, $plate) {
                $q->where(function ($sq) use ($subject, $type) {
                    $sq->where('subject_id', $subject->id)
                       ->where('subject_type', $type);
                });
                if (!empty($opName)) {
                    $q->orWhereHasMorph('subject', [ExitOperator::class], function ($oq) use ($opName, $plate) {
                        $oq->where('name', $opName);
                        if (!empty($plate) && $plate !== 'S/P') {
                            $oq->where('tractor_plate', $plate);
                        }
                    });
                }
            })
            ->whereDoesntHave('shipmentOrders')
            ->delete();

        return response()->json([
            'success'  => true,
            'message'  => "¡Entrada registrada exitosamente para la orden {$order->folio} con el operador {$subject->name}!",
            'log'      => $log,
            'entry_at' => $now->toDateTimeString(),
        ]);
    }

    /**
     * Reporte de Salidas de Operadores (Formato de Vigilancia Física - Base de Datos)
     */
    public function exitsReport(Request $request)
    {
        $inertiaProps = $this->buildExitsReportData($request);
        return Inertia::render('Surveillance/ExitsReport', $inertiaProps);
    }

    /**
     * Export Control de Salidas Report to Excel
     */
    public function exportExitsReport(Request $request)
    {
        $data = $this->buildExitsReportData($request);
        $headings = [
            'Toneladas Cargadas',
            'No. de Orden Asignado',
            'Folio Ticket',
            'Fecha de Salida',
            'Hora de Registro en Caseta',
            'Producto',
            'Nombre de Operador',
            'Línea Transportista',
            'Cliente',
            'Consignado',
            'Tipo de Unidad',
            'Placas',
            'Estatus / Motivo',
        ];

        $excelRows = array_map(function ($r) {
            $statusOrReason = !empty($r['is_entry_cancelled'])
                ? ('ENTRADA CANCELADA: ' . ($r['cancel_reason'] ?? ''))
                : 'SALIDA AUTORIZADA';

            return [
                $r['tons'] ?? '0.000',
                $r['order_folio'] ?? 'S/O',
                $r['ticket_folio'] ?? 'S/T',
                $r['exit_date'] ?? '',
                $r['caseta_time'] ?? '',
                $r['product'] ?? '',
                $r['operator_name'] ?? '',
                $r['transport_line'] ?? '',
                $r['client'] ?? '',
                $r['consignee'] ?? '',
                $r['unit_type'] ?? '',
                $r['plates'] ?? '',
                $statusOrReason,
            ];
        }, $data['rows'] ?? []);

        $filename = 'reporte_salidas_' . ($data['start_date'] ?? now()->toDateString()) . '.xlsx';
        return Excel::download(new SimpleArrayExport($headings, $excelRows), $filename);
    }

    private function buildExitsReportData(Request $request): array
    {
        $startDate = $request->input('start_date', $request->input('date', Carbon::today()->toDateString()));
        $endDate = $request->input('end_date', $startDate);
        $programFilter = trim($request->input('program', ''));
        $consigneeFilter = trim($request->input('consignee', ''));
        $clientFilter = trim($request->input('client', ''));

        $range = OperationalTimeHelper::getOperationalRange($startDate, $endDate);

        // Fetch only logs where exit was explicitly marked (exit_at IS NOT NULL) within the operational/date range
        $logs = AccessLog::with([
            'subject',
            'user',
            'shipmentOrders.items.product',
            'shipmentOrders.client',
            'shipmentOrders.weight_ticket',
            'shipmentOrders.loadingOrders.weight_ticket',
            'shipmentOrders.origin',
        ])
            ->whereNotNull('exit_at')
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere('notes', 'not like', '%[ENTRADA CANCELADA:%');
            })
            ->where(function ($q) use ($startDate, $endDate, $range) {
                $q->whereBetween('exit_at', $range)
                  ->orWhere(function ($w) use ($startDate, $endDate) {
                      $w->whereDate('exit_at', '>=', $startDate)
                        ->whereDate('exit_at', '<=', $endDate);
                  });
            })
            ->orderBy('exit_at', 'asc')
            ->get();

        $allRows = [];

        foreach ($logs as $log) {
            $subject = $log->subject;
            $orders = $log->shipmentOrders;

            $isEntryCancelled = false;
            $cancelReason = null;
            if (!empty($log->notes) && preg_match('/\[ENTRADA CANCELADA:\s*(.*?)\]/i', (string) $log->notes, $matches)) {
                $isEntryCancelled = true;
                $cancelReason = trim($matches[1]);
            }

            if ($orders && $orders->count() > 0) {
                foreach ($orders as $order) {
                    $ticket = $this->resolveOrderTicket($order);

                    $tons = 0.0;
                    if ($isEntryCancelled) {
                        $tons = 0.0;
                    } elseif ($ticket && $ticket->net_weight > 0) {
                        $tons = $ticket->net_weight >= 100 ? ($ticket->net_weight / 1000) : (float)$ticket->net_weight;
                    } elseif ($order->items && $order->items->sum('quantity') > 0) {
                        $tons = (float)$order->items->sum('quantity');
                    } else {
                        $tons = (float)($order->programmed_tons ?? 0);
                    }

                    $exitDateTime = $log->exit_at;
                    $entryDateTime = $log->entry_at ?? $log->created_at ?? $ticket?->weigh_in_at;

                    $productName = $order->items->first()?->product?->name ?? $order->product_text ?? $order->product ?? 'UREA INDUSTRIAL SUPERSACO 1000 KG ENV';
                    $clientName = $order->client?->business_name ?? $order->client?->name ?? $order->client_name ?? 'N/A';
                    $consigneeName = $order->consigned_to ?? $order->consignee ?? $order->destination ?? $clientName;

                    $allRows[] = [
                        'order_id'          => $order->id,
                        'tons'              => number_format($tons, 3, '.', ''),
                        'tons_raw'          => $tons,
                        'order_folio'       => $order->folio ?? $order->id,
                        'ticket_folio'      => $isEntryCancelled ? 'CANCELADA' : ($ticket?->ticket_number ?? $ticket?->folio ?? 'S/T'),
                        'exit_date'         => $exitDateTime ? Carbon::parse($exitDateTime)->format('d/m/Y') : Carbon::parse($startDate)->format('d/m/Y'),
                        'caseta_time'       => $entryDateTime ? Carbon::parse($entryDateTime)->format('h:i a') : '09:00 a. m.',
                        'product'           => $productName,
                        'operator_name'     => $order->operator_name ?? $subject?->name ?? 'N/A',
                        'transport_line'    => $order->transport_company ?? $subject?->transport_line ?? 'N/A',
                        'client'            => $clientName,
                        'consignee'         => $consigneeName,
                        'unit_type'         => $order->unit_type ?? $subject?->unit_type ?? 'FULL PLATAFORMA',
                        'plates'            => $order->tractor_plate ?? $subject?->tractor_plate ?? 'S/P',
                        'is_entry_cancelled'=> $isEntryCancelled,
                        'cancel_reason'     => $cancelReason,
                    ];
                }
            } else if ($subject) {
                // AccessLog without explicit linked orders (fallback entry)
                $exitDateTime = $log->exit_at;
                $entryDateTime = $log->entry_at ?? $log->created_at;

                $allRows[] = [
                    'order_id'          => 'log-' . $log->id,
                    'tons'              => '0.000',
                    'tons_raw'          => 0.0,
                    'order_folio'       => 'S/O',
                    'ticket_folio'      => $isEntryCancelled ? 'CANCELADA' : 'S/T',
                    'exit_date'         => $exitDateTime ? Carbon::parse($exitDateTime)->format('d/m/Y') : Carbon::parse($startDate)->format('d/m/Y'),
                    'caseta_time'       => $entryDateTime ? Carbon::parse($entryDateTime)->format('h:i a') : 'N/A',
                    'product'           => 'N/A',
                    'operator_name'     => $subject->name ?? 'N/A',
                    'transport_line'    => $subject->transport_line ?? 'N/A',
                    'client'            => 'N/A',
                    'consignee'         => 'N/A',
                    'unit_type'         => $subject->unit_type ?? 'FULL PLATAFORMA',
                    'plates'            => $subject->tractor_plate ?? 'S/P',
                    'is_entry_cancelled'=> $isEntryCancelled,
                    'cancel_reason'     => $cancelReason,
                ];
            }
        }

        // Distinct list for programs/products
        $programsList = array_values(array_unique(array_filter(array_merge(
            Product::pluck('name')->toArray(),
            array_column($allRows, 'product'),
            ['SADER', 'UREA INDUSTRIAL SUPERSACO 1000 KG ENV', 'UREA A GRANEL']
        ))));
        sort($programsList);

        // Distinct list for clients
        $clientsList = array_values(array_unique(array_filter(array_merge(
            Client::pluck('business_name')->toArray(),
            array_column($allRows, 'client')
        ))));
        sort($clientsList);

        // Distinct list for consignees
        $consigneesList = array_values(array_unique(array_filter(array_merge(
            ShipmentOrder::whereNotNull('consigned_to')->where('consigned_to', '!=', '')->distinct()->pluck('consigned_to')->toArray(),
            ShipmentOrder::whereNotNull('destination')->where('destination', '!=', '')->distinct()->pluck('destination')->toArray(),
            array_column($allRows, 'consignee')
        ))));
        sort($consigneesList);

        // Apply filters to rows
        $rows = array_values(array_filter($allRows, function ($r) use ($programFilter, $clientFilter, $consigneeFilter) {
            if (!empty($programFilter)) {
                $prod = mb_strtoupper($r['product'] ?? '');
                $pFilter = mb_strtoupper($programFilter);
                if (strpos($prod, $pFilter) === false) {
                    return false;
                }
            }
            if (!empty($clientFilter)) {
                $cli = mb_strtoupper($r['client'] ?? '');
                $cFilter = mb_strtoupper($clientFilter);
                if (strpos($cli, $cFilter) === false) {
                    return false;
                }
            }
            if (!empty($consigneeFilter)) {
                $cons = mb_strtoupper($r['consignee'] ?? '');
                $cnFilter = mb_strtoupper($consigneeFilter);
                if (strpos($cons, $cnFilter) === false) {
                    return false;
                }
            }
            return true;
        }));

        $totalTons = array_sum(array_column($rows, 'tons_raw'));
        $totalUnits = count($rows);
        $avgTons = $totalUnits > 0 ? ($totalTons / $totalUnits) : 0.0;

        return [
            'date'            => $startDate,
            'start_date'      => $startDate,
            'end_date'        => $endDate,
            'filters'         => [
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'program'    => $programFilter,
                'client'     => $clientFilter,
                'consignee'  => $consigneeFilter,
            ],
            'programs_list'   => $programsList,
            'clients_list'    => $clientsList,
            'consignees_list' => $consigneesList,
            'rows'            => $rows,
            'summary'         => [
                'total_tons'  => number_format($totalTons, 3, '.', ''),
                'total_units' => $totalUnits,
                'average'     => number_format($avgTons, 3, '.', ''),
            ],
            'supervisor'      => 'C. José Alfredo Fernández Jiadan',
            'position'        => 'Jefe de Vigilancia Física',
            'company'         => 'Pro- Agroindustria',
        ];
    }

    // History endpoint for AJAX/Pagination
    public function history(Request $request)
    {
        $query = AccessLog::with(['subject', 'user', 'shipmentOrders'])
            ->whereNotNull('exit_at')
            ->orderBy('exit_at', 'desc');

        if ($request->has('date')) {
            $range = OperationalTimeHelper::getOperationalRange($request->date);
            $query->whereBetween('entry_at', $range);
        }

        return response()->json($query->paginate(15));
    }

    /**
     * Submodule: Reportes de Entradas Canceladas
     */
    public function cancelledEntriesReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::today()->toDateString());
        $endDate = $request->input('end_date', $startDate);

        $logs = AccessLog::with([
            'subject',
            'user',
            'shipmentOrders.client',
            'shipmentOrders.items.product',
        ])
            ->where('notes', 'like', '%[ENTRADA CANCELADA:%')
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereDate('exit_at', '>=', $startDate)
                  ->whereDate('exit_at', '<=', $endDate);
            })
            ->orderBy('exit_at', 'desc')
            ->get();

        $rows = $logs->map(function ($log) {
            $notes = (string) ($log->notes ?? '');
            $reason = 'Entrada cancelada en vigilancia';
            if (preg_match('/\[ENTRADA CANCELADA:\s*(.*?)\]/s', $notes, $matches)) {
                $extracted = trim($matches[1]);
                if ($extracted !== '') {
                    $reason = $extracted;
                }
            }

            $orders = $log->shipmentOrders ?? collect();
            $folios = $orders->pluck('folio')->filter()->values()->all();
            $clients = $orders->map(fn($o) => $o->client?->business_name ?? $o->client_name)
                ->filter()
                ->unique()
                ->values()
                ->all();
            $products = $orders->flatMap(function ($o) {
                return ($o->items ?? collect())->map(fn($i) => $i->product?->name);
            })->filter()->unique()->values()->all();

            $subject = $log->subject;

            return [
                'id' => $log->id,
                'operator_name' => $subject?->operator_name ?? $subject?->name ?? 'N/A',
                'tractor_plate' => $subject?->tractor_plate ?? 'N/A',
                'trailer_plate' => $subject?->trailer_plate ?? 'N/A',
                'transport_line' => $subject?->transport_line ?? 'N/A',
                'economic_number' => $subject?->economic_number ?? 'N/A',
                'folios' => $folios,
                'clients' => $clients,
                'products' => $products,
                'entry_at' => $log->entry_at ? Carbon::parse($log->entry_at)->format('d/m/Y H:i') : '-',
                'cancelled_at' => $log->exit_at ? Carbon::parse($log->exit_at)->format('d/m/Y H:i') : '-',
                'reason' => $reason,
                'cancelled_by' => $log->user?->name ?? 'Vigilancia',
            ];
        })->values();

        return Inertia::render('Surveillance/Reports', [
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'rows' => $rows,
        ]);
    }

    /**
     * Export Cancelled Entries Report to Excel
     */
    public function exportCancelledEntriesReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::today()->toDateString());
        $endDate = $request->input('end_date', $startDate);
        $search = mb_strtolower(trim((string) $request->input('search', '')), 'UTF-8');

        $logs = AccessLog::with([
            'subject',
            'user',
            'shipmentOrders.client',
            'shipmentOrders.items.product',
        ])
            ->where('notes', 'like', '%[ENTRADA CANCELADA:%')
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereDate('exit_at', '>=', $startDate)
                  ->whereDate('exit_at', '<=', $endDate);
            })
            ->orderBy('exit_at', 'desc')
            ->get();

        $excelRows = [];
        foreach ($logs as $log) {
            $notes = (string) ($log->notes ?? '');
            $reason = 'Entrada cancelada en vigilancia';
            if (preg_match('/\[ENTRADA CANCELADA:\s*(.*?)\]/s', $notes, $matches)) {
                $extracted = trim($matches[1]);
                if ($extracted !== '') {
                    $reason = $extracted;
                }
            }

            $orders = $log->shipmentOrders ?? collect();
            $folios = $orders->pluck('folio')->filter()->values()->all();
            $clients = $orders->map(fn($o) => $o->client?->business_name ?? $o->client_name)
                ->filter()
                ->unique()
                ->values()
                ->all();
            $subject = $log->subject;
            $opName = $subject?->operator_name ?? $subject?->name ?? 'N/A';
            $tractorPlate = $subject?->tractor_plate ?? 'N/A';
            $trailerPlate = $subject?->trailer_plate ?? 'N/A';
            $transportLine = $subject?->transport_line ?? 'N/A';
            $cancelledBy = $log->user?->name ?? 'Vigilancia';

            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $opName,
                    $tractorPlate,
                    $trailerPlate,
                    $transportLine,
                    $reason,
                    $cancelledBy,
                    implode(' ', $folios),
                    implode(' ', $clients),
                ]), 'UTF-8');
                if (!str_contains($haystack, $search)) {
                    continue;
                }
            }

            $excelRows[] = [
                $log->exit_at ? Carbon::parse($log->exit_at)->format('d/m/Y H:i') : '-',
                $log->entry_at ? Carbon::parse($log->entry_at)->format('d/m/Y H:i') : '-',
                $opName,
                $tractorPlate,
                $trailerPlate,
                $transportLine,
                implode(', ', $folios) ?: 'Sin orden vinculada',
                implode(', ', $clients) ?: '-',
                $reason,
                $cancelledBy,
            ];
        }

        $headings = [
            'Fecha / Hora Cancelación',
            'Fecha / Hora Entrada',
            'Operador',
            'Placas Tracto',
            'Placas Remolque',
            'Línea Transportista',
            'Órdenes / Folios',
            'Cliente',
            'Motivo de Cancelación',
            'Registró',
        ];

        $filename = "entradas_canceladas_{$startDate}_al_{$endDate}.xlsx";
        return Excel::download(new SimpleArrayExport($headings, $excelRows), $filename);
    }
}
