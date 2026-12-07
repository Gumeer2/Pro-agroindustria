<?php

namespace App\Http\Controllers;

use App\Models\LoadingOrder;
use App\Models\WeightTicket;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use App\Models\Vessel; // Assuming we need this for origin/destination if related
use App\Models\VesselOperator; // Legacy fallback?
use App\Models\ShipmentOrder;
use App\Models\ShipmentProcessHistory;
use App\Models\ShipmentSamplingIncident;
use App\Helpers\OperationalTimeHelper;






class WeightTicketController extends Controller
{
    /**
     * Determine if a ShipmentOrder belongs to the Ammonia (Amoniaco) workflow.
     */
    private function isAmmoniaOrder(?\App\Models\ShipmentOrder $order): bool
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

    public function index(Request $request)
    {
        $activeTab = $request->input('tab', 'sale');

        // 2. Pending Exit (Ticket In Progress OR Status Loading)
        $query = LoadingOrder::with([
            'client',
            'driver',
            'vehicle',
            'product',
            'weight_ticket',
            'exit_operator',
            'vessel_operator',
            'shipment_order.items.product',
            'shipment_order.client',
            'vessel'
        ])
            ->whereHas('weight_ticket', function ($q) {
                $q->where('weighing_status', 'in_progress')
                    ->where('is_burreo', false);
            })
            // VALIDATION: Hide units for Vessels with Foreman + External Warehouse until they register Dock Trip
            ->whereNot(function ($q) {
                $q->whereNotNull('vessel_id')
                    ->whereHas('vessel', function ($v) {
                        $v->where('has_chief_foreman', true)
                            ->where('is_external_warehouse', true);
                    })
                    ->whereNull('vessel_operator_trip_id');
            });

        if ($request->filled('client_id')) {
            $clientId = $request->client_id;
            if ($activeTab === 'sale') {
                $query->whereHas('shipment_order', function ($sub) use ($clientId) {
                    $sub->where('client_id', $clientId);
                });
            } else {
                $query->where(function ($q) use ($clientId) {
                    $q->where('client_id', $clientId)
                        ->orWhereHas('vessel', function ($v) use ($clientId) {
                            $v->where('client_id', $clientId);
                        });
                });
            }
        }

        if ($request->filled('product_id')) {
            // Check direct, shipment order items, and sales order product
            $query->where(function ($q) use ($request) {
                $q->where('product_id', $request->product_id)
                    ->orWhereHas('shipment_order.items', function ($sub) use ($request) {
                        $sub->where('product_id', $request->product_id);
                    })
                    ->orWhereHas('shipment_order.sales_order', function ($sub) use ($request) {
                        $sub->where('product_id', $request->product_id);
                    });
            });
        }

        if ($request->filled('warehouse')) {
            $query->where('warehouse', $request->warehouse);
        }

        if ($request->filled('presentation')) {
            $query->whereHas('shipment_order', function ($sub) use ($request) {
                $sub->where('presentation', $request->presentation);
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('folio', 'like', "%{$search}%")
                    ->orWhere('operator_name', 'like', "%{$search}%")
                    ->orWhere('tractor_plate', 'like', "%{$search}%")
                    ->orWhere('trailer_plate', 'like', "%{$search}%")
                    ->orWhereHas('shipment_order', function ($sub) use ($search) {
                        $sub->where('folio', 'like', "%{$search}%")
                            ->orWhere('operator_name', 'like', "%{$search}%")
                            ->orWhere('tractor_plate', 'like', "%{$search}%")
                            ->orWhere('trailer_plate', 'like', "%{$search}%");
                    });
            });
        }

        // NEW: Calculate Total Active Units across all tabs (sale + vessel)
        // This ignores the 'tab' filter but respects all other filters (search, client, product, etc)
        $total_active_units = (clone $query)->count();

        if ($activeTab === 'sale') {
            $query->whereNotNull('shipment_order_id');
        } else {
            $query->whereNull('shipment_order_id');
        }

        if ($request->filled('scale_id')) {
            $scaleId = $request->scale_id;
            $query->whereHas('weight_ticket', function ($q) use ($scaleId) {
                $q->where('scale_id', $scaleId);
            });
        }



        // Clone query BEFORE pagination to get dynamic filter options
        $all_pending = (clone $query)->get();

        // Restore Filter Options (Nested relations for dynamic selection)
        // Dynamic Filter Options (Only what is in the table after ALL filters)
        $warehouses = $all_pending->pluck('warehouse')->unique()->filter()->values();

        // Products: ONLY those present in the current filtered list
        $productIds = $all_pending->flatMap(function ($order) {
            $ids = [];
            if ($order->product_id)
                $ids[] = $order->product_id;
            if ($order->shipment_order?->product_id)
                $ids[] = $order->shipment_order->product_id;
            if ($order->shipment_order?->sales_order?->product_id)
                $ids[] = $order->shipment_order->sales_order->product_id;
            return $ids;
        })->unique()->filter()->values();

        $products = \App\Models\Product::whereIn('id', $productIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        $clientIds = $all_pending->flatMap(function ($order) use ($activeTab) {
            $ids = [];
            if ($activeTab === 'sale') {
                if ($order->shipment_order?->client_id) {
                    $ids[] = $order->shipment_order->client_id;
                }
            } else {
                if ($order->client_id) {
                    $ids[] = $order->client_id;
                }
                if ($order->vessel?->client_id) {
                    $ids[] = $order->vessel->client_id;
                }
            }
            return $ids;
        })->unique()->filter()->values();

        $clients = \App\Models\Client::whereIn('id', $clientIds)
            ->orderBy('business_name')
            ->get(['id', 'business_name']);

        $pending_exit_paginated = $query->orderBy('entry_at', 'asc')
            ->paginate(10)
            ->withQueryString()
            ->through(function ($order) {
                // Prioritize active (in_progress) ticket over cancelled ones
                $ticket = $order->weight_ticket;
                if ($ticket && $ticket->weighing_status === 'cancelled') {
                    // This logic is mostly for safety as the query filters in_progress, 
                    // but sometimes primary weight_ticket relation might catch an older one first.
                    $activeTicket = \App\Models\WeightTicket::where('loading_order_id', $order->id)
                        ->where('weighing_status', 'in_progress')
                        ->first();
                    $ticket = $activeTicket ?: $ticket;
                }

                $operatorName = $order->operator_name ?? $order->driver->name ?? 'N/A';
                $tractorPlate = $order->tractor_plate;
                $trailerPlate = $order->trailer_plate ?? 'N/A';

                if ($order->shipment_order_id && $order->shipment_order) {
                    $operatorName = $order->shipment_order->operator_name ?? $operatorName;
                    $tractorPlate = $order->shipment_order->tractor_plate ?? $tractorPlate;
                    $trailerPlate = $order->shipment_order->trailer_plate ?? $trailerPlate;
                }

                $programmedWeight = $order->shipment_order?->programmed_tons ?? $order->programmed_tons ?? 'N/A';
                if ($order->shipment_order) {
                    $rawSoPlan = $order->shipment_order->stowage_plan;
                    $soPlanArr = is_string($rawSoPlan) ? (json_decode($rawSoPlan, true) ?: []) : (is_array($rawSoPlan) ? $rawSoPlan : []);
                    $slStatus = $soPlanArr['second_lot_status'] ?? null;
                    if (!empty($slStatus) && in_array($slStatus, ['in_progress', 'lot_assigned'], true) && isset($soPlanArr['remaining_programmed_tons']) && (float) $soPlanArr['remaining_programmed_tons'] > 0) {
                        $programmedWeight = (float) $soPlanArr['remaining_programmed_tons'];
                    }
                }
                $presentation = $order->shipment_order?->presentation ?? 'GRANEL';
                $productName = $order->product?->name ?? $order->shipment_order?->product?->name ?? $order->shipment_order?->product ?? 'N/A';

                // If it's Envasado, ensure we show the bag size
                if (strtoupper($presentation) === 'ENVASADO') {
                    $sacksCount = $order->shipment_order?->sacks_count;
                    // If productName doesn't contain the size but sacksCount looks like it has it (e.g. "25 KG")
                    if (!preg_match('/\d+\s*KG/i', $productName) && $sacksCount && preg_match('/\d+\s*KG/i', $sacksCount)) {
                        $productName .= " - " . $sacksCount;
                    }
                }

                $canDestare = true;
                $destareBlockTitle = null;
                $destareBlockMessage = null;
                $destareBadgeText = 'Pendiente Carga';

                if ($order->shipment_order_id && $order->shipment_order) {
                    $hasLoadedFinished = $this->isOrderReadyAfterLoadOrTranspaleo($order->shipment_order);
                    $isAmmonia = $this->isAmmoniaOrder($order->shipment_order);
                    if (!$hasLoadedFinished) {
                        $canDestare = false;
                        $destareBlockTitle = "Carga No Finalizada";
                        $moduleLabel = $isAmmonia ? "Llenaderas (Producción)" : "Gestión de Proceso de Embarques";
                        $destareBlockMessage = "<p class='text-sm'>La orden de embarque <b>" . ($order->shipment_order->folio ?? $order->folio) . "</b> aún no ha sido marcada como finalizada en el módulo de <b>{$moduleLabel}</b>.</p><p class='text-xs text-amber-700 bg-amber-50 p-2.5 rounded-lg mt-2 border border-amber-200'>Debe iniciar y finalizar la carga en {$moduleLabel} antes de poder realizar el destare.</p>";
                    }

                    // Candado estricto: Para producto envasado, requerir las muestras validadas y guardadas
                    $samplingCheck = $this->checkOrderSamplingValidation($order);
                    if ($samplingCheck['is_envasado'] && !$samplingCheck['is_completed']) {
                        $targetSamples = $samplingCheck['target_samples'] ?? 80;
                        $canDestare = false;
                        $destareBadgeText = "Muestreo Incompleto (" . $samplingCheck['samples_count'] . "/{$targetSamples})";
                        $destareBlockTitle = "Muestreo de Ensacadora Incompleto";
                        $destareBlockMessage = "<p class='text-sm'>La orden de embarque <b>" . ($order->shipment_order->folio ?? $order->folio) . "</b> requiere que se hayan <b>validado y guardado las {$targetSamples} muestras de ensacadora</b> y haya sido liberada por Supervisión PROAGRO.</p><p class='text-xs text-amber-700 bg-amber-50 p-2.5 rounded-lg mt-2 border border-amber-200'>Actualmente cuenta con <b>" . $samplingCheck['samples_count'] . " de {$targetSamples} muestras</b>.</p>";
                    }
                }

                return [
                    'id' => $order->id,
                    'folio' => $order->folio,
                    'provider' => $order->shipment_order?->client?->business_name ?? $order->shipment_order?->client?->name ?? $order->client_name,
                    'product' => $productName,
                    'entry_weight' => $ticket->tare_weight,
                    'vehicle_plate' => $tractorPlate,
                    'trailer_plate' => $trailerPlate,
                    'driver' => $operatorName,
                    'transport_line' => $order->transport_company,
                    'economic_number' => $order->economic_number ?? 'N/A',
                    'warehouse' => $order->warehouse ?? 'N/A',
                    'cubicle' => $order->cubicle ?? 'N/A',
                    'reference' => $order->reference ?? ($order->shipment_order?->customer_reference ?? 'N/A'),
                    'consignee' => $order->consignee ?? ($order->shipment_order?->consignee ?? 'N/A'),
                    'programmed_weight' => $programmedWeight,
                    'entry_at' => $order->entry_at,
                    'type' => $order->shipment_order_id ? 'sale' : 'vessel',
                    'oe_folio' => $order->shipment_order?->folio ?? 'N/A',
                    'can_destare' => $canDestare,
                    'has_loaded_finished' => $canDestare,
                    'destare_badge_text' => $destareBadgeText,
                    'destare_block_title' => $destareBlockTitle,
                    'destare_block_message' => $destareBlockMessage,
                    'samples_count' => $samplingCheck['samples_count'] ?? 0,
                    'real_transport_line' => $order->shipment_order_id
                        ? ($order->exit_operator->real_transport_line ?? (\App\Models\ExitOperator::where('name', $order->operator_name)->where('tractor_plate', $order->tractor_plate)->value('real_transport_line') ?? $order->transport_company))
                        : ($order->vessel_operator->transporter_line ?? (\App\Models\VesselOperator::where('operator_name', $order->operator_name)->where('tractor_plate', $order->tractor_plate)->value('transporter_line') ?? $order->transport_company)),
                    'vessel_name' => $order->vessel->name ?? 'N/A',
                    'unit_type' => $order->shipment_order_id
                        ? ($order->exit_operator->unit_type ?? (\App\Models\ExitOperator::where('name', $order->operator_name)->where('tractor_plate', $order->tractor_plate)->value('unit_type') ?? ($order->shipment_order->unit_type ?? 'N/A')))
                        : 'N/A',
                ];
            });

        return Inertia::render('Scale/Index', [
            'pending_entry' => [], // Removed submodule mapping as requested
            'pending_exit' => $pending_exit_paginated,
            'total_active_units' => $total_active_units, // Added specifically for the menu button count
            'clients' => $clients,
            'products' => $products,
            'warehouses' => $warehouses,
            'filters' => $request->only(['client_id', 'product_id', 'warehouse', 'presentation', 'search', 'tab']),
        ]);
    }

    // --- Ticket Management Section ---

    public function tickets(Request $request)
    {
        // Auto-sync any existing cancelled vessel orders in loading_orders
        LoadingOrder::where(function ($q) {
            $q->whereNotNull('vessel_id')->orWhereNull('shipment_order_id');
        })
            ->whereHas('weight_ticket', function ($q) {
                $q->where('weighing_status', 'cancelled');
            })
            ->where(function ($q) {
                $q->where('status', '!=', 'cancelled')
                    ->orWhere('destare_status', '!=', 'completed');
            })
            ->update([
                'status' => 'cancelled',
                'destare_status' => 'completed',
            ]);

        $filters = $request->only(['search', 'date', 'tab', 'status', 'scale_id']);
        $activeTab = $request->input('tab', 'sale');
        $status = $request->input('status', 'active'); // Default to active (pending + completed)

        $query = WeightTicket::with([
            'loadingOrder' => function ($q) {
                // Vessel / Import
                $q->with(['client', 'product', 'driver', 'vehicle', 'vessel.client', 'vessel.product', 'sales_order', 'shipment_order.client', 'shipment_order.items.product']);
            },
            'shipmentOrder' => function ($q) {
                // Sales / Export
                $q->with(['client', 'product', 'driver', 'vehicle', 'sales_order.product', 'items.product']);
            },
            'weighmaster',
            'documenter'
        ])
            ->where('is_burreo', false) // EXCLUDE BURREO
            ->where(function ($q) {
                // EXCLUDE ORPHANED TICKETS: Must have at least one valid link
                $q->has('loadingOrder')->orHas('shipmentOrder');
            });

        // Status Filtering
        if ($status === 'active') {
            $query->whereIn('weighing_status', ['in_progress', 'completed']);
        } elseif ($status === 'pending') {
            $query->where('weighing_status', 'in_progress');
        } elseif ($status === 'completed') {
            $query->where('weighing_status', 'completed');
        } elseif ($status === 'cancelled') {
            $query->where('weighing_status', 'cancelled');
        }

        // Tab Filtering
        if ($activeTab === 'sale') {
            // "Ventas" (SALIDA) must have a Shipment Order AND NOT be linked to a Vessel
            $query->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('shipment_order_id')
                        ->whereHas('loadingOrder', function ($lo) {
                            $lo->whereNull('vessel_id');
                        });
                })->orWhere(function ($sub) {
                    $sub->whereHas('loadingOrder', function ($lo) {
                        $lo->whereNotNull('shipment_order_id')
                            ->whereNull('vessel_id');
                    });
                })->orWhere(function ($sub) {
                    // Legacy ShipmentOrder tickets without loadingOrder
                    $sub->whereNotNull('shipment_order_id')
                        ->whereDoesntHave('loadingOrder');
                });
            });
        } elseif ($activeTab === 'vessel') {
            // "Barcos/Descarga" (DESCARGA) is everything else:
            // 1. Has a Vessel linked
            // 2. OR Does not have a Shipment Order linked
            $query->where(function ($q) {
                $q->whereHas('loadingOrder', function ($lo) {
                    $lo->whereNotNull('vessel_id')
                        ->orWhereNull('shipment_order_id');
                })->orWhere(function ($sub) {
                    $sub->whereNull('shipment_order_id')
                        ->whereDoesntHave('loadingOrder');
                });
            });
        }

        $query->orderByRaw('LENGTH(ticket_number) DESC')
            ->orderBy('ticket_number', 'desc')
            ->orderBy('created_at', 'desc');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhereHas('loadingOrder', function ($lo) use ($search) {
                        $lo->where('folio', 'like', "%{$search}%")
                            ->orWhere('operator_name', 'like', "%{$search}%")
                            ->orWhere('tractor_plate', 'like', "%{$search}%");
                    })
                    ->orWhereHas('shipmentOrder', function ($so) use ($search) {
                        $so->where('folio', 'like', "%{$search}%")
                            ->orWhere('operator_name', 'like', "%{$search}%")
                            ->orWhere('tractor_plate', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('date')) {
            $range = OperationalTimeHelper::getOperationalRange($request->date);
            $query->whereBetween('created_at', $range);
        }

        $tickets = $query->paginate(10)
            ->withQueryString()
            ->through(function ($ticket) {
                // Robust Resolution for Client and Product
                $loadingOrder = $ticket->loadingOrder;
                $shipmentOrder = $ticket->shipmentOrder ?? $loadingOrder?->shipment_order;

                // Determine if it's a Sale-related operation (O.E.)
                $isSale = $shipmentOrder && (!$loadingOrder || empty($loadingOrder->vessel_id));

                // Folio resolution
                $folio = $shipmentOrder->folio ?? ($loadingOrder->folio ?? ($ticket->folio ?? 'N/A'));

                // Driver/Vehicle resolution
                $driver = $loadingOrder->operator_name ?? ($shipmentOrder->operator_name ?? 'N/A');
                $plate = $loadingOrder->tractor_plate ?? ($shipmentOrder->tractor_plate ?? 'N/A');

                if ($isSale) {
                    $driver = $shipmentOrder->operator_name ?? $driver;
                    $plate = $shipmentOrder->tractor_plate ?? $plate;
                }

                // 1. Resolve Product Name
                $productName = 'N/A';
                if ($isSale && $shipmentOrder) {
                    // Try items first
                    $productName = $shipmentOrder->items->first()?->product?->name
                        ?? (is_string($shipmentOrder->product) ? $shipmentOrder->product : ($shipmentOrder->product->name ?? 'N/A'));
                } elseif ($loadingOrder && $loadingOrder->vessel) {
                    $productName = $loadingOrder->vessel->product->name ?? 'N/A';
                }

                if ($productName === 'N/A' && $loadingOrder) {
                    $productName = $loadingOrder->product?->name
                        ?? (is_string($loadingOrder->product) ? $loadingOrder->product : 'N/A');
                }

                // 2. Resolve Provider Name (Client / Vessel)
                $providerName = 'N/A';
                if ($isSale && $shipmentOrder) {
                    // Priority for Sales: Use OE commercial client
                    $providerName = $shipmentOrder->client->business_name ?? $shipmentOrder->client->name ?? 'N/A';
                } elseif ($loadingOrder && $loadingOrder->vessel) {
                    // Priority for Discharges: Use Vessel NAME (User's specific request)
                    $providerName = $loadingOrder->vessel->name ?? 'N/A';

                    // If name is missing, fallback to client
                    if ($providerName === 'N/A') {
                        $providerName = $loadingOrder->vessel->client->business_name ?? $loadingOrder->vessel->client->name ?? 'N/A';
                    }
                }

                // Final fallbacks for Provider (Scale entries might have a generic client 1)
                if ($providerName === 'N/A' || $providerName === 'PROAGRO') {
                    $providerName = $loadingOrder?->client_name
                        ?? ($loadingOrder?->client?->business_name
                            ?? ($shipmentOrder?->client?->business_name ?? 'N/A'));
                }

                $saleOrder = $shipmentOrder->sale_order_folio ?? ($loadingOrder->sale_order_folio ?? 'S/A');

                return [
                    'id' => $loadingOrder->id ?? ($shipmentOrder->id ?? $ticket->id),
                    'ticket_id' => $ticket->id,
                    'folio' => $folio,
                    'ticket_number' => $ticket->ticket_number,
                    'operation' => $isSale ? 'SALIDA' : 'DESCARGA',
                    'driver' => $driver,
                    'vehicle_plate' => $plate,
                    'product' => $productName,
                    'provider' => $providerName,
                    'sale_order' => $saleOrder,
                    'status' => $ticket->weighing_status,
                    'entry_at' => $ticket->weigh_in_at,
                    'exit_at' => $ticket->weigh_out_at,
                    'tare_weight' => $ticket->tare_weight,
                    'gross_weight' => $ticket->gross_weight,
                    'net_weight' => $ticket->net_weight,
                    'is_shipment_order' => !!$shipmentOrder,
                    'documenter' => $ticket->documenter?->name ?? 'N/A',
                    'weighmaster' => $ticket->weighmaster?->name ?? 'N/A',
                ];
            });

        return Inertia::render('Scale/Tickets/Index', [
            'tickets' => $tickets,
            'filters' => $filters
        ]);
    }

    public function editTicket($id)
    {
        // Try LoadingOrder first
        $order = LoadingOrder::with(['weight_ticket', 'client', 'vessel.client', 'product', 'shipment_order.client'])->find($id);

        if (!$order) {
            $order = \App\Models\ShipmentOrder::with(['weight_ticket', 'client', 'product', 'items.product'])->find($id);
        }

        if (!$order || !$order->weight_ticket) {
            return back()->withErrors(['error' => 'Ticket no encontrado.']);
        }

        $activeLots = \App\Models\Lot::where('status', 'open')->orderBy('created_at', 'desc')->get(['id', 'folio', 'observations']);
        $documenters = \App\Models\User::role('Documentador')->where('is_blocked', false)->orderBy('name')->get(['id', 'name']);

        $packagingTypes = \App\Models\ExitOperatorType::orderBy('name')->pluck('name')->filter()->values()->toArray();
        $defaultTypes = ['PRO-AGRO', 'FERTINAL'];
        foreach ($defaultTypes as $dt) {
            if (!in_array($dt, $packagingTypes)) {
                $packagingTypes[] = $dt;
            }
        }
        if (!empty($order->weight_ticket->packaging_type) && $order->weight_ticket->packaging_type !== 'N/A' && !in_array($order->weight_ticket->packaging_type, $packagingTypes)) {
            $packagingTypes[] = $order->weight_ticket->packaging_type;
        }

        return Inertia::render('Scale/Tickets/Edit', [
            'ticket' => $order->weight_ticket,
            'order' => $order,
            'active_lots' => $activeLots,
            'documenters' => $documenters,
            'packaging_types' => $packagingTypes,
        ]);
    }

    public function updateTicket(Request $request, $id)
    {
        // $id is Order ID (logic from edit link)
        $order = LoadingOrder::with('weight_ticket')->find($id);
        if (!$order)
            $order = \App\Models\ShipmentOrder::with(['weight_ticket'])->find($id);

        if (!$order)
            abort(404, 'Orden no encontrada');

        $ticket = $order->weight_ticket;

        $validated = $request->validate([
            'tare_weight' => 'required|numeric|min:0',
            'gross_weight' => 'required|numeric|min:0',
            'net_weight' => 'required|numeric|min:0', // calculated usually, but allowed to edit?
            'lot_id' => 'nullable|exists:lots,id',
            'packaging_type' => 'nullable|string',
            'warehouse' => 'nullable|string',
            'observations' => 'nullable|string',
            'documenter_id' => 'required|exists:users,id',
        ]);

        $ticket->update([
            'tare_weight' => $validated['tare_weight'],
            'gross_weight' => $validated['gross_weight'],
            'net_weight' => $validated['net_weight'],
            'lot_id' => $validated['lot_id'],
            'packaging_type' => $validated['packaging_type'],
            'documenter_id' => $validated['documenter_id'],
        ]);

        // Sync Sales Order if linked
        if ($order->sales_order_id) {
            $order->sales_order?->syncLoadedQuantity();
        } elseif ($order instanceof \App\Models\ShipmentOrder && $order->sales_order_id) {
            $order->sales_order?->syncLoadedQuantity();
        }

        // Actualizar TM y destared_tm si hay asignación vinculada a esta orden
        $editNetTons = round(($validated['net_weight'] ?? 0) / 1000, 2);
        if ($editNetTons > 0 && !empty($order->id)) {
            $assignments = \App\Models\ClientOperatorAssignment::where('loading_order_id', $order->id)->get();
            foreach ($assignments as $asg) {
                $presUpper = strtoupper(trim($asg->presentation ?? $order->shipment_order?->presentation ?? $order->presentation ?? ''));
                $isEnvasado = str_contains($presUpper, 'ENVAS') || str_contains($presUpper, 'SACO');
                if (!$isEnvasado) {
                    $asg->update([
                        'tm' => $editNetTons,
                        'destared_tm' => $editNetTons,
                    ]);
                }
            }
        }


        // Determine Warehouse to update in LoadingOrder and ShipmentOrder
        $finalWarehouse = null; // Default to null for cleanup
        if (!empty($validated['lot_id'])) {
            $lot = \App\Models\Lot::find($validated['lot_id']);
            if ($lot && $lot->warehouse) {
                $finalWarehouse = $lot->warehouse;
            }
        } elseif (!empty($validated['warehouse']) && $validated['warehouse'] !== 'N/A') {
            $finalWarehouse = $validated['warehouse'];
        }

        // Always ensure both the OE and the linked LoadingOrder reflect the correct warehouse
        // This update will now correctly set 'warehouse' to NULL if $finalWarehouse is null
        $order->update(['warehouse' => $finalWarehouse]);
        if ($order instanceof \App\Models\ShipmentOrder) {
            // Also update the first loading order to ensure data consistency for queries
            $order->loadingOrders()->first()?->update(['warehouse' => $finalWarehouse]);
        }

        // Also update Order observations if needed
        if ($request->has('observations')) {
            $order->update(['observations' => $validated['observations']]);
        }

        return redirect()->route('scale.tickets.index')->with('success', 'Ticket actualizado correctamente.');
    }

    public function destroyTicket($id)
    {
        try {
            DB::transaction(function () use ($id) {
                // $id is Order ID
                $order = LoadingOrder::with('weight_ticket')->findOrFail($id);

                if ($order->weight_ticket) {
                    $order->weight_ticket->delete();
                }

                // Sync Sales Order if linked
                if ($order->sales_order_id) {
                    $order->sales_order?->syncLoadedQuantity();
                }

                // Revert linked assignment if exists
                \App\Models\ClientOperatorAssignment::where('loading_order_id', $order->id)->update([
                    'tm' => \Illuminate\Support\Facades\DB::raw('COALESCE(original_tm, tm)'),
                    'destared_tm' => null,
                    'destare_status' => 'pending',
                    'destared_at' => null,
                    'loading_order_id' => null,
                ]);

                // Reset Order
                // "Authorized" allows creating a new ticket (Entry).
                $order->update([
                    'status' => 'authorized', // Revert to pre-scale status
                    'destare_status' => 'pending', // Reset to default (cannot be null)
                ]);

            });

            return redirect()->back()->with('success', 'Ticket eliminado permanentemente. La orden ha vuelto a estado "Autorizado".');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error deleting ticket: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Error al eliminar ticket: ' . $e->getMessage()]);
        }
    }

    public function cancelTicket(Request $request, $id)
    {
        $reason = trim((string) $request->input('reason', ''));

        try {
            DB::transaction(function () use ($id, $reason) {
                // $id can be LoadingOrder ID (UUID) or WeightTicket ID (int)
                $ticket = WeightTicket::find($id);
                $order = null;

                if ($ticket) {
                    $order = $ticket->loadingOrder;
                } else {
                    $order = LoadingOrder::find($id);
                    if ($order) {
                        $ticket = $order->weight_ticket ?? WeightTicket::where('loading_order_id', $order->id)->first();
                    }
                }

                if (!$ticket && !$order) {
                    throw new \Exception("Ticket u Orden no encontrada.");
                }

                // 1. Mark ticket as cancelled and record who cancelled it
                if ($ticket) {
                    $ticketUpdate = ['weighing_status' => 'cancelled'];
                    if (auth()->id()) {
                        $ticketUpdate['weighmaster_id'] = auth()->id();
                    }
                    $ticket->update($ticketUpdate);
                }

                // 2. Revert Loading Order status to allow re-processing if it was linked
                if ($order) {
                    $updatedObservations = trim((string) ($order->observations ?? ''));
                    if ($reason !== '') {
                        $cancelNote = "MOTIVO CANCELACIÓN: {$reason}";
                        $updatedObservations = $updatedObservations !== ''
                            ? "{$updatedObservations} | {$cancelNote}"
                            : $cancelNote;
                    }

                    $isVessel = $order->vessel_id || !$order->shipment_order_id;

                    if ($isVessel) {
                        $order->update([
                            'status' => 'cancelled',
                            'destare_status' => 'completed',
                            'observations' => $updatedObservations !== '' ? $updatedObservations : $order->observations,
                        ]);
                    } else {
                        $order->update([
                            'status' => 'authorized',
                            'destare_status' => 'pending',
                            'observations' => $updatedObservations !== '' ? $updatedObservations : $order->observations,
                        ]);

                        // Revert Shipment Order status if linked
                        if ($order->shipment_order_id) {
                            $order->shipment_order?->update(['status' => 'created']);
                        }

                        // Revert linked assignment if exists
                        \App\Models\ClientOperatorAssignment::where('loading_order_id', $order->id)->update([
                            'tm' => \Illuminate\Support\Facades\DB::raw('COALESCE(original_tm, tm)'),
                            'destared_tm' => null,
                            'destare_status' => 'pending',
                            'destared_at' => null,
                            'loading_order_id' => null,
                        ]);

                        // Sync Sales Order if linked
                        if ($order->sales_order_id) {
                            $order->sales_order?->syncLoadedQuantity();
                        }
                    }
                }

            });

            return redirect()->back()->with('success', 'Ticket cancelado correctamente. El registro permanece en el historial.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error cancelling ticket: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Error al cancelar ticket: ' . $e->getMessage()]);
        }
    }

    // --- New Methods for Entry MI / MP ---

    public function createEntry(Request $request)
    {
        $scaleId = $request->query('scale_id') ?? $request->cookie('selected_scale_id') ?? 1;

        $burreoVessels = Vessel::with(['client', 'product'])
            ->where('status', 'active')
            ->where('apt_operation_type', 'burreo')
            ->orderBy('created_at', 'desc')
            ->get();

        $burreoStats = [];
        foreach ($burreoVessels as $bv) {
            $burreoStats[] = \App\Services\BurreoWeightService::getVesselBurreoStats($bv->id);
        }

        return Inertia::render('Scale/EntryMP', [
            'active_scale_id' => (int) $scaleId,
            'burreo_vessels' => $burreoStats,
        ]);
    }

    public function createEntrySale(Request $request)
    {
        $scaleId = $request->query('scale_id') ?? $request->cookie('selected_scale_id') ?? 1;

        $pendingShipmentOrders = \App\Models\ShipmentOrder::where(function ($ticketQ) {
            $ticketQ->whereDoesntHave('weightTickets', function ($q) {
                $q->where('weighing_status', '!=', 'cancelled');
            })->orWhere(function ($splitQ) {
                $splitQ->where('stowage_plan', 'like', '%"second_lot_status":"pending_tare"%')
                    ->whereDoesntHave('weightTickets', function ($q) {
                        $q->where('weighing_status', 'in_progress');
                    });
            });
        })
            ->where('status', '!=', 'cancelled')
            ->where(function ($outer) {
                $outer->whereHas('accessLogs', function ($q) {
                    $q->where(function ($sq) {
                        $sq->where('access_logs.status', 'in_plant')
                           ->orWhereNotNull('access_logs.entry_at');
                    })
                    ->whereNull('access_logs.exit_at')
                    ->whereNotNull('access_logs.subject_id');
                })
                ->orWhere('folio', 'like', 'PA%-AMO-%')
                ->orWhere('product', 'like', '%AMON%');
            })
            ->with(['accessLogs' => function ($q) {
                $q->where(function ($sq) {
                    $sq->where('access_logs.status', 'in_plant')
                       ->orWhereNotNull('access_logs.entry_at');
                })
                ->whereNull('access_logs.exit_at')
                ->whereNotNull('access_logs.subject_id')
                ->with('subject')
                ->latest('access_logs.id');
            }])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($order) {
                $assignedOp = $order->accessLogs->first()?->subject;
                $opName = $order->operator_name ?: ($assignedOp?->name ?? 'S/A');
                return [
                    'id' => $order->id,
                    'folio' => $order->folio,
                    'operator_name' => $opName,
                ];
            });

        return Inertia::render('Scale/EntrySale', [
            'active_scale_id' => (int) $scaleId,
            'pending_shipment_orders' => $pendingShipmentOrders
        ]);
    }

    public function createExit(Request $request, $id = null)
    {
        $orderData = null;
        $order = null;
        $assignedLotId = null;

        if ($id) {
            $order = LoadingOrder::with(['client', 'product', 'driver', 'vehicle', 'transporter', 'weight_ticket', 'shipment_order.lot', 'vessel', 'lot'])
                ->findOrFail($id);

            // VALIDATION: For Sales / Shipment Orders, block destare if not finalized in Shipment Process module or sampling incomplete
            if ($order->shipment_order_id && $order->shipment_order) {
                // Candado estricto: Para producto envasado, requerir las muestras validadas y guardadas
                $samplingCheck = $this->checkOrderSamplingValidation($order);
                if ($samplingCheck['is_envasado'] && !$samplingCheck['is_completed']) {
                    $targetSamples = $samplingCheck['target_samples'] ?? 80;
                    return redirect()->route('scale.index', [
                        'scale_id' => $request->input('scale_id', 1),
                        'view' => 'table',
                        'tab' => 'sale',
                    ])->with('error', 'ALERTA: Operación Bloqueada. La orden de embarque (' . ($order->shipment_order->folio ?? $order->folio) . ') no puede destarar hasta que se hayan validado y guardado las ' . $targetSamples . ' muestras de ensacadora (lleva ' . $samplingCheck['samples_count'] . '/' . $targetSamples . ').');
                }

                $hasLoadedFinished = $this->isOrderReadyAfterLoadOrTranspaleo($order->shipment_order);
                if (!$hasLoadedFinished) {
                    $rawStowageCheck = $order->shipment_order->stowage_plan;
                    $stowageArrCheck = is_string($rawStowageCheck) ? json_decode($rawStowageCheck, true) : (is_array($rawStowageCheck) ? $rawStowageCheck : []);
                    if (($stowageArrCheck['weight_adjustment_status'] ?? null) === 'pending') {
                        return redirect()->route('scale.index', [
                            'scale_id' => $request->input('scale_id', 1),
                            'view' => 'table',
                            'tab' => 'sale',
                        ])->with('error', 'ALERTA: Operación Bloqueada. La orden de embarque (' . ($order->shipment_order->folio ?? $order->folio) . ') se encuentra en proceso de AJUSTE DE PESO en Almacén (APT).');
                    }

                    $moduleName = $this->isAmmoniaOrder($order->shipment_order)
                        ? 'Llenaderas (Producción)'
                        : 'Gestión de Proceso de Embarques';

                    return redirect()->route('scale.index', [
                        'scale_id' => $request->input('scale_id', 1),
                        'view' => 'table',
                        'tab' => 'sale',
                    ])->with('error', 'ALERTA: Operación Bloqueada. La orden de embarque (' . ($order->shipment_order->folio ?? $order->folio) . ') no ha finalizado su proceso de carga en el módulo de ' . $moduleName . '.');
                }
            }

            $assignedLotId = $order->shipment_order?->lot_id ?? $order->lot_id ?? null;

            $productName = 'N/A';
            if ($order->product_id) {
                $productName = $order->product->name ?? 'N/A';
            }
            if ($productName === 'N/A' && $order->shipment_order_id && $order->shipment_order) {
                $productName = $order->shipment_order->product ?? 'N/A'; // snapshot
                if ($productName === 'N/A') {
                    $productName = $order->shipment_order->items->first()?->product->name ?? 'N/A';
                }
            }

            // Programmed weight logic (In Tons for Sales/Salida as requested)
            $progWeight = 0;
            if ($order->shipment_order_id && $order->shipment_order) {
                if ($order->shipment_order->programmed_tons > 0) {
                    $progWeight = $order->shipment_order->programmed_tons; // Already in Tons
                } else {
                    $totalKg = $order->shipment_order->items->sum('requested_quantity') ?? 0;
                    $progWeight = $totalKg > 0 ? ($totalKg / 1000) : 0; // Convert to Tons
                }
            }

            $driver = $order->operator_name ?? ($order->driver->name ?? 'N/A');
            $tractorPlate = $order->tractor_plate ?? ($order->vehicle->plate ?? 'N/A');
            $trailerPlate = $order->trailer_plate ?? ($order->vehicle->trailer_plate ?? 'N/A');

            // SALES PRIORITY
            if ($order->shipment_order_id && $order->shipment_order) {
                $driver = $order->shipment_order->operator_name ?? $driver;
                $tractorPlate = $order->shipment_order->tractor_plate ?? $tractorPlate;
                $trailerPlate = $order->shipment_order->trailer_plate ?? $trailerPlate;
            }

            $assignedWarehouse = $order->shipment_order?->warehouse
                ?? $order->warehouse
                ?? $order->shipment_order?->lot?->warehouse
                ?? $order->lot?->warehouse
                ?? 'N/A';

            $warehouseStock = null;
            $orderProductType = \App\Services\UreaStockService::getOrderProductType($order);
            if ($assignedWarehouse && $assignedWarehouse !== 'N/A') {
                $whKey = \App\Services\UreaStockService::normalizeWarehouse($assignedWarehouse);
                if ($orderProductType && $whKey) {
                    $warehouseStock = \App\Services\UreaStockService::getWarehouseStock($orderProductType, $whKey);
                    if ($order->shipment_order_id && $warehouseStock <= 0) {
                        $productLabel = match ($orderProductType) {
                            'agricola' => 'Urea Agrícola',
                            'industrial' => 'Urea Industrial',
                            'automotriz' => 'Urea de Alta Pureza',
                            'importada' => 'Urea Importada',
                            'dap' => 'DAP (Fosfato Diamónico)',
                            default => 'Fertilizante',
                        };
                        return redirect()->route('scale.index', [
                            'scale_id' => $request->input('scale_id', 1),
                            'view' => 'table',
                            'tab' => 'sale',
                        ])->with('error', "ALERTA: Operación Bloqueada. No hay inventario disponible en {$whKey} para {$productLabel} (Stock disponible: " . number_format($warehouseStock, 2) . " TM).");
                    }
                }
            }

            // Presentation resolution
            $presentation = $order->shipment_order?->presentation
                ?? $order->presentation
                ?? 'GRANEL';

            // Find linked ClientOperatorAssignment or ExitOperator to obtain 'type' for ENVASADO
            $linkedSalesOrderId = $order->sales_order_id ?? $order->shipment_order?->sales_order_id;
            $candidateOperatorIds = [];
            if ($order->exit_operator_id) {
                $candidateOperatorIds[] = $order->exit_operator_id;
            }
            $opNames = array_filter([
                $order->operator_name,
                $order->shipment_order?->operator_name,
                $order->driver?->name,
            ]);
            foreach ($opNames as $name) {
                $ids = \App\Models\ExitOperator::where('name', $name)->pluck('id')->toArray();
                foreach ($ids as $idVal) {
                    if (!in_array($idVal, $candidateOperatorIds)) {
                        $candidateOperatorIds[] = $idVal;
                    }
                }
            }
            $cleanPlate = preg_replace('/[^A-Za-z0-9]/', '', $order->tractor_plate ?? $order->shipment_order?->tractor_plate ?? '');
            if (!empty($cleanPlate)) {
                $plateIds = \App\Models\ExitOperator::whereRaw("REPLACE(REPLACE(tractor_plate, '-', ''), ' ', '') = ?", [$cleanPlate])->pluck('id')->toArray();
                foreach ($plateIds as $pid) {
                    if (!in_array($pid, $candidateOperatorIds)) {
                        $candidateOperatorIds[] = $pid;
                    }
                }
            }

            $assignment = null;
            if (!empty($order->id)) {
                $assignment = \App\Models\ClientOperatorAssignment::where('loading_order_id', $order->id)->first();
            }
            if (!$assignment && $linkedSalesOrderId) {
                $assignmentQuery = \App\Models\ClientOperatorAssignment::where('sales_order_id', $linkedSalesOrderId);
                if (!empty($candidateOperatorIds)) {
                    $assignmentQuery->whereIn('operator_id', $candidateOperatorIds);
                }
                $assignment = (clone $assignmentQuery)
                    ->where(function ($q) use ($order) {
                        $q->whereNull('destare_status')
                          ->orWhere('destare_status', 'pending')
                          ->orWhere('loading_order_id', $order->id);
                    })
                    ->latest('updated_at')
                    ->first();

                if (!$assignment) {
                    $assignment = $assignmentQuery->latest('updated_at')->first();
                }
            }
            if (!$assignment && !empty($candidateOperatorIds)) {
                $assignment = \App\Models\ClientOperatorAssignment::whereIn('operator_id', $candidateOperatorIds)
                    ->latest('updated_at')
                    ->first();
            }

            $isAmmonia = ($order->shipment_order && $this->isAmmoniaOrder($order->shipment_order))
                || (str_contains(strtoupper((string)($order->folio ?? '')), '-AMO-'))
                || (str_contains(strtoupper((string)($productName ?? '')), 'AMON'));

            if (!$isAmmonia) {
                if ($presentation === 'GRANEL' && !empty($assignment?->presentation)) {
                    $presentation = $assignment->presentation;
                } elseif ($presentation === 'GRANEL' && !empty($candidateOperatorIds)) {
                    $opPres = \App\Models\ExitOperator::whereIn('id', $candidateOperatorIds)->whereNotNull('presentation')->value('presentation');
                    if ($opPres) {
                        $presentation = $opPres;
                    }
                }
            } else {
                $presentation = 'GRANEL';
            }

            $isEnvasado = !$isAmmonia && (mb_strtoupper(trim($presentation), 'UTF-8') === 'ENVASADO');

            // Detected packaging type from assignment / operator
            $detectedType = null;
            if ($isEnvasado) {
                $detectedType = $assignment?->type;
                if (!$detectedType && !empty($candidateOperatorIds)) {
                    $detectedType = \App\Models\ExitOperator::whereIn('id', $candidateOperatorIds)
                        ->whereNotNull('type')
                        ->where('type', '!=', '')
                        ->latest('updated_at')
                        ->value('type');
                }
                if (!$detectedType) {
                    $obsToScan = ($order->observations ?? '') . ' ' . ($order->shipment_order?->observations ?? '');
                    if (preg_match('/TIPO DE SACO:\s*([^,\r\n;\s]+)/i', $obsToScan, $matches)) {
                        $detectedType = trim($matches[1]);
                    }
                }
            }

            // Determine packaging_type for orderData
            $packagingType = 'N/A';
            if (!$isAmmonia) {
                if (!empty($order->weight_ticket?->packaging_type) && $order->weight_ticket->packaging_type !== 'N/A') {
                    $packagingType = $order->weight_ticket->packaging_type;
                } elseif ($isEnvasado && !empty($detectedType)) {
                    $packagingType = $detectedType;
                }
            }

            $rawStowage = $order->shipment_order?->stowage_plan;
            $stowageData = is_string($rawStowage) ? (json_decode($rawStowage, true) ?: []) : (is_array($rawStowage) ? $rawStowage : []);

            $secondLotStatus = $stowageData['second_lot_status'] ?? null;
            $splitLotRound = (int) ($stowageData['split_lot_round'] ?? (!empty($secondLotStatus) ? 2 : 1));
            $isSecondLotTicket = !empty($secondLotStatus) && in_array($secondLotStatus, ['in_progress', 'lot_assigned', 'completed'], true);
            $isThirdLotTicket = $isSecondLotTicket && $splitLotRound >= 3;
            $firstTicketNetTons = isset($stowageData['first_ticket_net_tons']) ? (float) $stowageData['first_ticket_net_tons'] : 0.0;
            $secondTicketNetTons = isset($stowageData['second_ticket_net_tons']) ? (float) $stowageData['second_ticket_net_tons'] : 0.0;
            $remainingProgrammedTons = isset($stowageData['remaining_programmed_tons']) ? (float) $stowageData['remaining_programmed_tons'] : null;

            $effectiveProgWeight = ($isSecondLotTicket && $remainingProgrammedTons !== null && $remainingProgrammedTons > 0)
                ? $remainingProgrammedTons
                : $progWeight;

            $orderData = [
                'id' => $order->id,
                'folio' => $order->folio,
                'is_ammonia' => $isAmmonia,
                'provider' => $order->shipment_order?->client?->business_name
                    ?? $order->shipment_order?->client?->name
                    ?? ($order->client_name ?? ($order->client->business_name ?? 'N/A')),
                'product' => $productName,
                'driver' => $driver,
                'vehicle_plate' => $tractorPlate,
                'trailer_plate' => $trailerPlate,
                'transport_line' => $order->transport_company ?? ($order->transporter->name ?? 'N/A'),
                'entry_weight' => $order->weight_ticket->tare_weight ?? 0,
                'warehouse' => $assignedWarehouse,
                'cubicle' => $order->shipment_order?->lot?->cubicle ?? $order->cubicle ?? 'N/A',
                'lot_id' => $assignedLotId,
                'lot_folio' => $order->shipment_order?->lot?->folio ?? $order->lot?->folio ?? null,
                'lot_observations' => $order->shipment_order?->lot?->observations ?? $order->weight_ticket?->lot?->observations ?? null,
                'reference' => $order->reference ?? ($order->request_id ?? ''),
                'consignee' => $order->consignee ?? ($order->consigned_to ?? ''),
                'programmed_weight' => $effectiveProgWeight,
                'original_programmed_tons' => $order->shipment_order->programmed_tons ?? $progWeight,
                'is_second_lot_ticket' => $isSecondLotTicket,
                'is_third_lot_ticket' => $isThirdLotTicket,
                'split_lot_round' => $splitLotRound,
                'second_lot_status' => $secondLotStatus,
                'first_ticket_net_tons' => $firstTicketNetTons,
                'first_ticket_number' => $stowageData['first_ticket_number'] ?? null,
                'first_lot_folio' => $stowageData['first_lot_folio'] ?? null,
                'first_warehouse' => $stowageData['first_warehouse'] ?? null,
                'second_ticket_net_tons' => $secondTicketNetTons,
                'second_ticket_number' => $stowageData['second_ticket_number'] ?? null,
                'second_lot_folio' => $stowageData['second_lot_folio'] ?? null,
                'second_warehouse' => $stowageData['second_warehouse'] ?? null,
                'remaining_programmed_tons' => $remainingProgrammedTons,
                'type' => $order->shipment_order_id ? 'sale' : 'vessel',
                'presentation' => $presentation,
                'packaging_type' => $packagingType,
                'programmed_tons' => $effectiveProgWeight,
                'oe_folio' => $order->shipment_order?->folio ?? null,
                'observations' => $order->observations ?? '',
                'is_external_warehouse' => (bool) ($order->vessel?->is_external_warehouse ?? false),
                'has_chief_foreman' => (bool) ($order->vessel?->has_chief_foreman ?? false),
                'vessel_id' => $order->vessel_id,
                'vessel_name' => $order->vessel?->name,
                'vessel_operation_type' => $order->vessel_operator_trip?->operation_type 
                    ?? $order->vessel?->operation_type 
                    ?? $order->vessel?->service_type 
                    ?? 'Descarga',
                'stowage_plan' => $stowageData,
                'weight_adjustment_status' => $stowageData['weight_adjustment_status'] ?? null,
                'weight_adjustment_notes' => $stowageData['weight_adjustment_notes'] ?? null,
                'weight_adjustment_resolution_notes' => $stowageData['weight_adjustment_resolution_notes'] ?? null,
                'weight_adjustment_diff' => $stowageData['weight_adjustment_diff'] ?? null,
                'weight_adjustment_requested_at' => $stowageData['weight_adjustment_requested_at'] ?? null,
                'adjustment' => $stowageData['adjustment'] ?? null,
                'warehouse_stock' => $warehouseStock,
            ];
        }

        $activeLots = \App\Models\Lot::where(function ($q) use ($assignedLotId) {
            $q->where('status', 'open');
            if ($assignedLotId) {
                $q->orWhere('id', $assignedLotId);
            }
        })->orderBy('created_at', 'desc')->get(['id', 'folio', 'warehouse', 'observations']);

        $documenters = \App\Models\User::role('Documentador')->where('is_blocked', false)->orderBy('name')->get(['id', 'name']);

        $scaleId = $request->input('scale_id') ?? $request->cookie('selected_scale_id') ?? 1;

        $packagingTypes = \App\Models\ExitOperatorType::orderBy('name')->pluck('name')->filter()->values()->toArray();
        $defaultTypes = ['PRO-AGRO', 'FERTINAL'];
        foreach ($defaultTypes as $dt) {
            if (!in_array($dt, $packagingTypes)) {
                $packagingTypes[] = $dt;
            }
        }
        if (!empty($packagingType) && $packagingType !== 'N/A' && !in_array($packagingType, $packagingTypes)) {
            $packagingTypes[] = $packagingType;
        }

        return Inertia::render('Scale/ExitMP', [
            'order' => $orderData,
            'active_scale_id' => (int) $scaleId,
            'active_lots' => $activeLots,
            'documenters' => $documenters,
            'packaging_types' => $packagingTypes,
        ]);
    }

    public function returnForWeightAdjustment(Request $request, $id)
    {
        try {
            $order = LoadingOrder::with(['shipment_order'])->find($id);
            if (!$order) {
                $order = ShipmentOrder::find($id);
            }
            if (!$order) {
                return response()->json(['message' => 'Orden no encontrada.'], 404);
            }

            $shipmentOrder = $order instanceof ShipmentOrder ? $order : $order->shipment_order;
            if (!$shipmentOrder) {
                return response()->json(['message' => 'No se encontró la orden de embarque asociada.'], 404);
            }

            $validated = $request->validate([
                'reason' => 'required|string|max:1000',
                'weight' => 'nullable|numeric',
                'diff_text' => 'nullable|string|max:255',
            ]);

            $history = ShipmentProcessHistory::where('shipment_order_id', $shipmentOrder->id)->latest()->first();

            $rawStowage = $history?->stowage_plan ?: $shipmentOrder->stowage_plan ?: [];
            $stowagePlan = is_string($rawStowage) ? (json_decode($rawStowage, true) ?: []) : (is_array($rawStowage) ? $rawStowage : []);

            $weightVal = !empty($validated['weight']) ? (float)$validated['weight'] : null;
            $weightText = $weightVal ? number_format($weightVal, 2) . ' kg' : 'N/A';
            $diffText = $validated['diff_text'] ?? '';

            $stowagePlan['weight_adjustment_status'] = 'pending';
            $stowagePlan['weight_adjustment_notes'] = $validated['reason'];
            $stowagePlan['weight_adjustment_weight'] = $weightVal;
            $stowagePlan['weight_adjustment_diff'] = $diffText;
            $stowagePlan['weight_adjustment_requested_at'] = now()->toIso8601String();
            $stowagePlan['weight_adjustment_requested_by'] = auth()->user()?->name ?? 'Operador de Báscula';

            // Regresar la orden al estado pendiente/en proceso de carga para que no pueda destarar hasta ser liberada
            $shipmentOrder->update([
                'status' => 'loading',
                'loading_finished_at' => null,
                'stowage_plan' => $stowagePlan,
            ]);

            if ($history) {
                $history->update([
                    'status' => 'loading',
                    'finished_at' => null,
                    'stowage_plan' => $stowagePlan,
                ]);
            }

            // Registrar incidencia en ShipmentSamplingIncident
            $fullReason = "Regreso de Báscula por Ajuste de Peso: " . $validated['reason'];
            if ($diffText) {
                $fullReason .= " (" . $diffText . ", Peso Báscula: " . $weightText . ")";
            }

            ShipmentSamplingIncident::create([
                'shipment_order_id' => $shipmentOrder->id,
                'order_folio' => $shipmentOrder->folio ?? $order->folio,
                'warehouse' => $shipmentOrder->warehouse ?? $history?->warehouse ?? 'Almacén',
                'unlocked_by_user_id' => auth()->id(),
                'unlocked_by_name' => auth()->user()?->name ?? 'Operador de Báscula',
                'assistant_name' => 'Báscula Salida',
                'unlock_count' => 1,
                'reason' => $fullReason,
                'unlocked_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Unidad regresada a Gestión de Proceso de Embarque (APT) para ajuste de peso exitosamente.',
            ]);
        } catch (\Throwable $e) {
            \Log::error("Error en returnForWeightAdjustment: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false,
                'message' => 'Error al regresar unidad: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function searchFolio(Request $request)
    {
        $rawFolio = trim((string) $request->input('folio'));

        if (!$rawFolio) {
            return response()->json(['error' => 'Por favor ingrese un folio.'], 400);
        }

        $folio = strtoupper(preg_replace('/^QR\s*[:#-]?\s*/i', '', $rawFolio));
        $folio = str_replace(["'", '/', '?', '_', '.'], '-', $folio);

        // Search in ShipmentOrders (Ordenes de Embarque) for Sales/Exit
        $order = \App\Models\ShipmentOrder::with(['client', 'items.product', 'driver', 'vehicle', 'transporter', 'sales_order.product'])
            ->where(function ($q) use ($folio, $rawFolio) {
                $q->where('folio', $folio)
                  ->orWhere('folio', $rawFolio)
                  ->orWhere('id', $rawFolio);
            })
            ->first();

        if (!$order) {
            $normalizedFolio = preg_replace('/[^A-Z0-9]/', '', $folio);
            if ($normalizedFolio !== '') {
                $stripNonAlnum = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(UPPER(%s), '-', ''), '_', ''), ' ', ''), '.', ''), \"'\", ''), '/', '')";
                $order = \App\Models\ShipmentOrder::with(['client', 'items.product', 'driver', 'vehicle', 'transporter', 'sales_order.product'])
                    ->whereRaw(sprintf($stripNonAlnum, 'folio') . ' = ?', [$normalizedFolio])
                    ->first();
            }
        }

        if (!$order) {
            return response()->json(['error' => 'Orden de Embarque no encontrada.'], 404);
        }

        // Check if ticket exists via weightTickets relation
        // Only block if there is an ACTIVE (non-cancelled) ticket, UNLESS the OE was enabled for a 2nd tare in another lot
        $rawOrderPlan = $order->stowage_plan;
        $orderPlanData = is_string($rawOrderPlan) ? (json_decode($rawOrderPlan, true) ?: []) : (is_array($rawOrderPlan) ? $rawOrderPlan : []);
        $isPendingSecondTare = (($orderPlanData['second_lot_status'] ?? null) === 'pending_tare');

        $hasActiveInProgressTicket = \App\Models\WeightTicket::where('shipment_order_id', $order->id)
            ->where('weighing_status', 'in_progress')
            ->exists();

        $hasAnyActiveTicket = \App\Models\WeightTicket::where('shipment_order_id', $order->id)
            ->where('weighing_status', '!=', 'cancelled')
            ->exists();

        if ($hasActiveInProgressTicket || ($hasAnyActiveTicket && !$isPendingSecondTare)) {
            return response()->json(['error' => 'Esta orden ya tiene un ticket de báscula activo generado.'], 403);
        }

        $isAmmonia = $this->isAmmoniaOrder($order);

        // VALIDATION: Must be scanned and assigned to an operator in Surveillance (Except for Ammonia procedure which skips Surveillance)
        $activeAccessLog = $order->accessLogs()
            ->where(function ($q) {
                $q->where('access_logs.status', 'in_plant')
                  ->orWhereNotNull('access_logs.entry_at');
            })
            ->whereNull('access_logs.exit_at')
            ->whereNotNull('access_logs.subject_id')
            ->with('subject')
            ->latest('access_logs.id')
            ->first();

        if (!$isAmmonia && (!$activeAccessLog || !$activeAccessLog->subject)) {
            return response()->json([
                'title' => 'Sin Entrada en Vigilancia',
                'error' => "ALERTA: La orden de embarque '{$order->folio}' no se puede tarar porque aún no ha sido escaneada ni asignada a un operador en Vigilancia. Debe registrar su entrada en Vigilancia antes de realizar el pesaje de tara."
            ], 422);
        }

        if ($activeAccessLog && $activeAccessLog->subject && isset($activeAccessLog->subject->status) && $activeAccessLog->subject->status === 'vetoed') {
            return response()->json([
                'title' => 'Operador Vetado',
                'error' => "ALERTA: El operador '{$activeAccessLog->subject->name}' asignado a esta orden en Vigilancia se encuentra VETADO."
            ], 403);
        }

        // Calculate Programmed Weight and Product from Items or Direct Columns
        $programmedWeight = 0;

        // Priority to programmed_tons (already in Tons)
        if (isset($order->programmed_tons) && $order->programmed_tons > 0) {
            $programmedWeight = (float) $order->programmed_tons;
        } else {
            // Fallback to items sum (usually in KG) -> convert to Tons
            $totalKg = $order->items->sum('requested_quantity') ?? 0;
            $programmedWeight = $totalKg > 0 ? ($totalKg / 1000) : 0;
        }

        $originalProgrammedWeight = $programmedWeight;
        if ($isPendingSecondTare && isset($orderPlanData['remaining_programmed_tons']) && (float) $orderPlanData['remaining_programmed_tons'] > 0) {
            $programmedWeight = (float) $orderPlanData['remaining_programmed_tons'];
        }

        $productName = $order->items->first()?->product->name ?? ($order->sales_order?->product?->name ?? 'N/A');
        // Priority if product column exists directly
        if (!empty($order->product) && is_string($order->product)) {
            $productName = $order->product;
        }

        $productId = $order->items->first()?->product_id ?? $order->sales_order?->product_id;

        // Operator resolution: prioritize operator assigned in Vigilancia
        $exitOperator = null;
        if ($activeAccessLog && $activeAccessLog->subject instanceof \App\Models\ExitOperator) {
            $exitOperator = $activeAccessLog->subject;
        }

        if (!$exitOperator) {
            $operatorName = trim((string) $order->operator_name);
            $tractorPlate = preg_replace('/[^A-Za-z0-9]/', '', (string) $order->tractor_plate);

            if ($operatorName !== '') {
                $exitOperator = \App\Models\ExitOperator::where('name', 'like', "%{$operatorName}%")
                    ->get()
                    ->filter(function ($op) use ($tractorPlate) {
                        $opPlate = preg_replace('/[^A-Za-z0-9]/', '', (string) $op->tractor_plate);
                        return $tractorPlate === '' || $opPlate === $tractorPlate;
                    })
                    ->first();

                if (!$exitOperator) {
                    $exitOperator = \App\Models\ExitOperator::where('name', 'like', "%{$operatorName}%")->first();
                }
            }
        }

        if ($exitOperator && isset($exitOperator->status) && $exitOperator->status === 'vetoed') {
            return response()->json([
                'title' => 'Operador Vetado',
                'error' => "ALERTA: El operador '{$exitOperator->name}' asignado a esta orden se encuentra VETADO."
            ], 403);
        }

        $operatorId = $exitOperator?->id;
        $operatorName = $exitOperator?->name ?? ($order->operator_name ?: 'N/A');
        $tractorPlate = $exitOperator?->tractor_plate ?? ($order->tractor_plate ?: 'N/A');
        $trailerPlate = !empty($order->trailer_plate) ? $order->trailer_plate : ($exitOperator?->trailer_plate ?: 'N/A');
        $transportLine = $exitOperator?->real_transport_line ?? ($exitOperator?->transport_line ?? ($order->transport_company ?? ($order->transporter->name ?? 'N/A')));
        $economicNumber = $exitOperator?->economic_number ?? ($order->economic_number ?? 'N/A');

        return response()->json([
            'id' => $order->id,
            'folio' => $order->folio,
            'provider' => $order->client->business_name ?? ($order->client->name ?? 'N/A'),
            'driver' => $operatorName,
            'vehicle_plate' => $tractorPlate,
            'trailer_plate' => $trailerPlate,
            'vehicle_type' => $order->unit_type ?? ($exitOperator?->unit_type ?? 'N/A'),
            'transport_line' => $transportLine,
            'economic_number' => $economicNumber,
            'product' => $productName,
            'product_id' => $productId,
            'exit_operator_id' => $operatorId,
            'origin' => $order->origin,
            'reference' => $order->customer_reference,
            'consignee' => $order->consigned_to ?? ($order->consignee ?? ''),
            'destination' => $order->destination,
            'bill_of_lading' => $order->carta_porte ?? ($order->bill_of_lading ?? ''),
            'withdrawal_letter' => $order->sale_order_folio ?? '',
            'presentation' => $order->presentation ?? 'GRANEL', // Crucial for dynamic validation
            'programmed_weight' => $programmedWeight,
            'original_programmed_weight' => $originalProgrammedWeight,
            'is_second_lot_tare' => $isPendingSecondTare,
            'split_lot_round' => $isPendingSecondTare ? ((int) ($orderPlanData['split_lot_round'] ?? 2)) : 1,
            'first_ticket_net_tons' => $isPendingSecondTare ? ((float) ($orderPlanData['first_ticket_net_tons'] ?? 0)) : null,
            'first_ticket_number' => $isPendingSecondTare ? ($orderPlanData['first_ticket_number'] ?? null) : null,
            'first_lot_folio' => $isPendingSecondTare ? ($orderPlanData['first_lot_folio'] ?? null) : null,
            'second_ticket_net_tons' => $isPendingSecondTare ? ((float) ($orderPlanData['second_ticket_net_tons'] ?? 0)) : null,
            'second_ticket_number' => $isPendingSecondTare ? ($orderPlanData['second_ticket_number'] ?? null) : null,
            'second_lot_folio' => $isPendingSecondTare ? ($orderPlanData['second_lot_folio'] ?? null) : null,
            'remaining_programmed_tons' => $isPendingSecondTare ? $programmedWeight : null,
            'unit_type' => $order->unit_type ?? ($exitOperator?->unit_type ?? 'N/A'), // Unified for frontend
            'linked_full_info' => \App\Models\WeightTicket::where('companion_shipment_order_id', $order->id)
                ->where('weighing_status', '!=', 'cancelled')
                ->latest()
                ->first()?->only(['full_part', 'shipment_order_id']) ?? null,
        ]);
    }



    public function searchQr(Request $request)
    {
        $qr = trim($request->input('qr', ''));

        if (!$qr) {
            return response()->json(['error' => 'Por favor ingrese un folio o código QR.'], 400);
        }

        $operator = null;

        // 1. Check for Vessel Operator QR format: OP {id}|{name} or OP:{id} or OP-{id} or OP{id}
        if (preg_match('/^OP[\s:\-]?(\d+)/i', $qr, $matches)) {
            $operatorId = $matches[1];
            $operator = VesselOperator::with(['vessel.client', 'vessel.product'])->find($operatorId);
        }

        // 2. Search by numeric ID in VesselOperator
        if (!$operator && is_numeric($qr)) {
            $operator = VesselOperator::with(['vessel.client', 'vessel.product'])->find($qr);
        }

        // 3. Search by Folio of LoadingOrder (e.g. 31034, TK-31034, or OE folio PA2026-AMO-0001)
        if (!$operator) {
            $normalizedQr = strtoupper(str_replace(["'", '/', '?', '_', '.'], '-', $qr));
            $loadingOrder = LoadingOrder::with([
                'vessel_operator.vessel.client',
                'vessel_operator.vessel.product',
                'vessel.client',
                'vessel.product',
                'weight_ticket',
                'shipment_order',
            ])
                ->where(function ($q) use ($qr, $normalizedQr) {
                    $q->where('folio', $qr)
                        ->orWhere('folio', $normalizedQr)
                        ->orWhereHas('weight_ticket', fn($w) => $w->where('ticket_number', $qr)->orWhere('ticket_number', 'TK-' . $qr))
                        ->orWhereHas('shipment_order', fn($so) => $so->where('folio', $qr)->orWhere('folio', $normalizedQr));
                })
                ->latest()
                ->first();

            if ($loadingOrder) {
                if ($loadingOrder->shipment_order_id && $request->input('context') !== 'apt') {
                    return response()->json([
                        'type' => 'loading_order',
                        'id' => $loadingOrder->id,
                    ]);
                }
                if ($loadingOrder->vessel_operator) {
                    $operator = $loadingOrder->vessel_operator;
                } elseif ($loadingOrder->vessel_operator_id) {
                    $operator = VesselOperator::with(['vessel.client', 'vessel.product'])->find($loadingOrder->vessel_operator_id);
                } elseif ($loadingOrder->vessel_id) {
                    $cleanPlate = preg_replace('/[^A-Za-z0-9]/', '', $loadingOrder->tractor_plate ?? '');
                    $operator = VesselOperator::with(['vessel.client', 'vessel.product'])
                        ->where('vessel_id', $loadingOrder->vessel_id)
                        ->where(function ($q) use ($loadingOrder, $cleanPlate) {
                            $q->where('operator_name', $loadingOrder->operator_name);
                            if (!empty($cleanPlate)) {
                                $q->orWhereRaw("REPLACE(REPLACE(tractor_plate, '-', ''), ' ', '') = ?", [$cleanPlate]);
                            }
                        })
                        ->latest()
                        ->first();
                }
            }
        }

        // 4. Search by Tractor Plate in VesselOperator
        if (!$operator) {
            $cleanPlate = preg_replace('/[^A-Za-z0-9]/', '', $qr);
            if (!empty($cleanPlate)) {
                $operator = VesselOperator::with(['vessel.client', 'vessel.product'])
                    ->whereRaw("REPLACE(REPLACE(tractor_plate, '-', ''), ' ', '') = ?", [$cleanPlate])
                    ->latest()
                    ->first();
            }
        }

        // 5. If found as VesselOperator, execute full check and return
        if ($operator) {
            // ARCHIVE CHECK: If vessel is inactive or already departed, block ALL operations immediately
            // requested message: "ALERTA: El barco asociado a este operador no está en operación"
            if (!$operator->vessel || !$operator->vessel->is_active) {
                return response()->json([
                    'error' => 'ALERTA: El barco asociado a este operador no está en operación.',
                    'blocked' => true
                ], 403);
            }

            // BEFORE suggesting a new entry, check if this operator already has an active order "In Plant"
            $activeOrder = LoadingOrder::with(['client', 'product', 'vessel', 'shipment_order.client'])
                ->where(function ($q) {
                    $q->where('status', 'loading')
                        ->orWhere('status', 'authorized')
                        ->orWhere('destare_status', 'pending');
                })
                ->where('status', '!=', 'completed')
                ->where('status', '!=', 'closed')
                ->where('status', '!=', 'cancelled')
                ->where('destare_status', '!=', 'completed')
                ->where('tractor_plate', $operator->tractor_plate)
                ->orderBy('created_at', 'desc')
                ->first();

            if ($activeOrder) {
                // ALERT LOGIC:
                // 1. If in APT context, only block if it already has a warehouse
                if ($request->input('context') === 'apt' && $activeOrder->warehouse !== null) {
                    return response()->json([
                        'error' => 'ALERTA: El operador no termina su proceso aún o está esperando destare. Ya cuenta con el almacén ' . $activeOrder->warehouse . ' asignado.',
                        'blocked' => true
                    ], 403);
                }

                // 2. If in Scale context (Entry), always block
                if ($request->input('context') !== 'apt') {
                    return response()->json([
                        'error' => 'ALERTA: El operador no termina su proceso aún o está esperando destare.',
                        'blocked' => true
                    ], 403);
                }

                // 3. Otherwise (In APT and NO warehouse yet), return the active order for assignment
                return response()->json([
                    'type' => 'loading_order',
                    'id' => $activeOrder->id,
                    'provider' => $activeOrder->shipment_order?->client?->business_name
                        ?? $activeOrder->shipment_order?->client?->name
                        ?? ($activeOrder->client_name ?? ($activeOrder->client->name ?? ($operator->vessel->client->name ?? 'N/A'))),
                    'driver' => $activeOrder->operator_name ?? 'N/A',
                    'vehicle_plate' => $activeOrder->tractor_plate ?? 'N/A',
                    'product' => $activeOrder->product?->name ?? ($operator->vessel->product->name ?? 'N/A'),
                    'origin' => $activeOrder->origin ?? ($operator->vessel->origin ?? 'N/A'),
                    'status' => $activeOrder->status,
                    'warehouse' => $activeOrder->warehouse,
                    'cubicle' => $activeOrder->cubicle,
                    'vessel_etb' => $operator->vessel->etb,
                    'force_burreo' => false,
                    'apt_operation_type' => $operator->vessel->apt_operation_type ?? 'scale',
                    'has_chief_foreman' => (bool) ($operator->vessel->has_chief_foreman ?? false),
                    'is_external_warehouse' => (bool) ($operator->vessel->is_external_warehouse ?? false),
                ]);
            }

            // Suggest Withdrawal Letter ID logic
            $lastOrder = ShipmentOrder::latest()->first();
            $nextFolio = 1;
            if ($lastOrder && $lastOrder->withdrawal_letter) {
                $nums = preg_replace('/[^0-9]/', '', $lastOrder->withdrawal_letter);
                if (is_numeric($nums)) {
                    $nextFolio = intval($nums) + 1;
                }
            }
            $suggestedWithdrawal = str_pad($nextFolio, 5, '0', STR_PAD_LEFT);

            $isBurreoVessel = $operator->vessel->apt_operation_type === 'burreo';
            $burreoAvgWeightKg = $isBurreoVessel ? \App\Services\BurreoWeightService::getAverageWeightKgForOperator($operator->id) : null;

            return response()->json([
                'type' => 'vessel_operator',
                'id' => null, // No Order ID yet
                'vessel_operator_id' => $operator->id,
                'vessel_id' => $operator->vessel_id,
                'provider' => $operator->vessel->client->business_name ?? ($operator->vessel->client->name ?? 'N/A'),
                'client_id' => $operator->vessel->client_id ?? null,
                'product' => $operator->vessel->product->name ?? 'N/A',
                'product_id' => $operator->vessel->product_id ?? null,
                'reference' => 'Barco: ' . $operator->vessel->name,
                'transport_line' => $operator->transporter_line,
                'driver' => $operator->operator_name,
                'vehicle_type' => $operator->unit_type,
                'vehicle_plate' => $operator->tractor_plate,
                'trailer_plate' => $operator->trailer_plate,
                'economic_number' => $operator->economic_number,
                'origin' => $operator->vessel->origin ?? 'Puerto',
                'suggested_withdrawal_letter' => $suggestedWithdrawal,
                'status' => 'new_entry',
                'vessel_etb' => $operator->vessel->etb,
                'force_burreo' => false,
                'is_burreo' => $isBurreoVessel,
                'burreo_avg_weight_tm' => $burreoAvgWeightKg ? round($burreoAvgWeightKg / 1000, 3) : null,
                'apt_operation_type' => $operator->vessel->apt_operation_type ?? 'scale',
                'vessel_operator_id_val' => $operator->id, // Added this to be explicit
                'has_chief_foreman' => (bool) ($operator->vessel->has_chief_foreman ?? false),
                'is_external_warehouse' => (bool) ($operator->vessel->is_external_warehouse ?? false),
            ]);
        }

        return response()->json(['error' => 'Orden o QR no encontrado'], 404);
    }

    public function storeEntry(Request $request)
    {
        $validated = $request->validate([
            'shipment_order_id' => 'nullable|uuid', // Sales Order ID (ShipmentOrder)
            'vessel_id' => 'nullable|exists:vessels,id',
            // Manual / Derived Fields
            'client_id' => 'nullable|exists:clients,id',
            'product_id' => 'nullable|exists:products,id',

            // Text Fallbacks for Snapshot
            'provider' => 'nullable|string',
            'product' => 'nullable|string',

            'withdrawal_letter' => 'nullable|string',
            'reference' => 'nullable|string',
            'consignee' => 'nullable|string',
            'destination' => 'nullable|string',
            'origin' => 'nullable|string',
            'bill_of_lading' => 'nullable|string',

            // Transport info (Snapshot)
            'driver' => 'required|string',
            'vehicle_plate' => 'required|string',
            'trailer_plate' => 'nullable|string',
            'vehicle_type' => 'nullable|string',
            'transport_line' => 'required|string',
            'economic_number' => 'nullable|string',

            // Scale info
            'tare_weight' => 'required|numeric|min:1',
            'container_type' => 'nullable|string',
            'container_id' => 'nullable|string',
            'observations' => 'nullable|string',
            'scale_id' => 'nullable|integer',
            'exit_operator_id' => 'nullable|exists:exit_operators,id',
            'vessel_operator_id' => 'nullable|exists:vessel_operators,id',
            // Full Support
            'companion_shipment_order_id' => 'nullable|uuid',
            'full_part' => 'nullable|string|in:primera,segunda',
        ]);

        $shipmentOrderId = !empty($validated['shipment_order_id']) ? $validated['shipment_order_id'] : null;
        $shipmentOrder = null;

        if ($shipmentOrderId) {
            $shipmentOrder = \App\Models\ShipmentOrder::with(['sales_order.product', 'items.product'])->find($shipmentOrderId);
            if ($shipmentOrder) {
                $rawOrderPlan = $shipmentOrder->stowage_plan;
                $orderPlanData = is_string($rawOrderPlan) ? (json_decode($rawOrderPlan, true) ?: []) : (is_array($rawOrderPlan) ? $rawOrderPlan : []);
                $isPendingSecondTare = (($orderPlanData['second_lot_status'] ?? null) === 'pending_tare');

                // Check if already has an active ticket
                $hasInProgressTicket = \App\Models\WeightTicket::where('shipment_order_id', $shipmentOrderId)
                    ->where('weighing_status', 'in_progress')
                    ->exists();
                $existingTicket = \App\Models\WeightTicket::where('shipment_order_id', $shipmentOrderId)
                    ->where('weighing_status', '!=', 'cancelled')
                    ->exists();

                if ($hasInProgressTicket || ($existingTicket && !$isPendingSecondTare)) {
                    return back()->withErrors(['error' => "OPERACIÓN BLOQUEADA: La orden de embarque '{$shipmentOrder->folio}' ya cuenta con un ticket de báscula activo."]);
                }

                $isAmmonia = $this->isAmmoniaOrder($shipmentOrder);

                // Check Surveillance scan & operator assignment (Except for Ammonia procedure which skips Surveillance)
                $hasSurveillanceAccess = $shipmentOrder->accessLogs()
                    ->where(function ($q) {
                        $q->where('access_logs.status', 'in_plant')
                           ->orWhereNotNull('access_logs.entry_at');
                    })
                    ->whereNull('access_logs.exit_at')
                    ->whereNotNull('access_logs.subject_id')
                    ->exists();

                if (!$isAmmonia && !$hasSurveillanceAccess) {
                    return back()->withErrors([
                        'error' => "OPERACIÓN BLOQUEADA: La orden de embarque '{$shipmentOrder->folio}' no puede tararse porque aún no ha sido escaneada ni asignada a un operador en Vigilancia."
                    ]);
                }

                $unitTypeUpper = strtoupper((string) ($shipmentOrder->unit_type ?? ($request->input('unit_type') ?? '')));
                if (str_contains($unitTypeUpper, 'FULL')) {
                    if (empty($validated['full_part'])) {
                        return back()->withErrors([
                            'full_part' => 'Para unidades FULL debe seleccionar si corresponde a Primera o Segunda Parte.'
                        ]);
                    }
                    if (empty($validated['companion_shipment_order_id'])) {
                        return back()->withErrors([
                            'companion_shipment_order_id' => 'Para unidades FULL debe seleccionar la OE de la otra parte (Primera/Segunda Parte).'
                        ]);
                    }
                }
            }
        }

        $companionShipmentOrderId = !empty($validated['companion_shipment_order_id']) ? $validated['companion_shipment_order_id'] : null;
        if ($companionShipmentOrderId) {
            $companionOrder = \App\Models\ShipmentOrder::with(['sales_order.product', 'items.product'])->find($companionShipmentOrderId);
            if ($companionOrder) {
                $isCompanionAmmonia = $this->isAmmoniaOrder($companionOrder);
                $hasCompanionAccess = $companionOrder->accessLogs()
                    ->where(function ($q) {
                        $q->where('access_logs.status', 'in_plant')
                           ->orWhereNotNull('access_logs.entry_at');
                    })
                    ->whereNull('access_logs.exit_at')
                    ->whereNotNull('access_logs.subject_id')
                    ->exists();

                if (!$isCompanionAmmonia && !$hasCompanionAccess) {
                    return back()->withErrors([
                        'error' => "OPERACIÓN BLOQUEADA: La orden complementaria '{$companionOrder->folio}' no puede tararse porque aún no ha sido escaneada ni asignada a un operador en Vigilancia."
                    ]);
                }
            }
        }

        try {
            DB::transaction(function () use ($validated, $shipmentOrderId, $shipmentOrder) {
                // Retrieve Sales Order ID from Shipment Order if possible
                $salesOrderId = null;
                if ($shipmentOrderId) {
                    $salesOrderId = \App\Models\ShipmentOrder::where('id', $shipmentOrderId)->value('sales_order_id');
                }

                // Ensure nullable integer fields are strictly NULL if empty
                $vesselId = !empty($validated['vessel_id']) ? $validated['vessel_id'] : null;
                $productId = !empty($validated['product_id']) ? $validated['product_id'] : null;
                $clientId = !empty($validated['client_id']) ? $validated['client_id'] : 1;
                $scaleId = !empty($validated['scale_id']) ? $validated['scale_id'] : ($request->cookie('selected_scale_id') ? (int) $request->cookie('selected_scale_id') : 1);
                $exitOperatorId = !empty($validated['exit_operator_id']) ? $validated['exit_operator_id'] : null;
                $vesselOperatorId = !empty($validated['vessel_operator_id']) ? $validated['vessel_operator_id'] : null;

                if (!$exitOperatorId && !empty($validated['driver'])) {
                    $exitOperatorId = \App\Models\ExitOperator::where('name', $validated['driver'])->value('id');
                }
                if (!$exitOperatorId && $shipmentOrderId) {
                    $soOpName = \App\Models\ShipmentOrder::where('id', $shipmentOrderId)->value('operator_name');
                    if ($soOpName) {
                        $exitOperatorId = \App\Models\ExitOperator::where('name', $soOpName)->value('id');
                    }
                    if (!$exitOperatorId && isset($shipmentOrder)) {
                        $activeAccessLog = $shipmentOrder->accessLogs()
                            ->where(function ($q) {
                                $q->where('access_logs.status', 'in_plant')
                                   ->orWhereNotNull('access_logs.entry_at');
                            })
                            ->whereNull('access_logs.exit_at')
                            ->whereNotNull('access_logs.subject_id')
                            ->latest('access_logs.id')
                            ->first();
                        if ($activeAccessLog && ($activeAccessLog->subject_type === 'App\Models\ExitOperator' || $activeAccessLog->subject instanceof \App\Models\ExitOperator)) {
                            $exitOperatorId = $activeAccessLog->subject_id;
                        }
                    }
                }

                $vessel = $vesselId ? Vessel::find($vesselId) : null;
                $isBurreo = $vessel && $vessel->apt_operation_type === 'burreo';

                if ($isBurreo) {
                    // Burreo Logic if needed
                }

                $vesselOperatorTripId = null;

                // [MOD] Preventive Check: Avoid duplicate entries for external warehouses
                if ($vessel && $vessel->is_external_warehouse) {
                    $existingOrder = LoadingOrder::where('vessel_id', $vesselId)
                        ->where('vessel_operator_id', $vesselOperatorId)
                        ->where('status', 'weighing_in')
                        ->exists();

                    if ($existingOrder) {
                        return back()->withErrors(['error' => 'OPERACIÓN BLOQUEADA: Esta unidad ya tiene una entrada activa en Báscula. Debe completar su ciclo (Muelle/Salida).']);
                    }
                }

                // [MOD] In the MI -> Muelle -> MP sequence, the trip doesn't exist yet at MI entry time.
                // Linking is now handled in DockTripController@store.

                // UNIFIED LOGIC: ALWAYS CREATE LOADING ORDER
                // Whether it came from a Vessel (Import) or ShipmentOrder (Export/Sales),
                // we create a specific operational "Trip" record (LoadingOrder).

                // Generate Folio
                $lastFolio = LoadingOrder::where('folio', 'REGEXP', '^[0-9]+$')
                    ->lockForUpdate()
                    ->max('folio');

                $nextFolioNum = max(intval($lastFolio) + 1, 30001);
                $folio = str_pad($nextFolioNum, 5, '0', STR_PAD_LEFT);

                $order = LoadingOrder::create([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'folio' => $folio,
                    'client_id' => $clientId,
                    'product_id' => $productId,
                    'vessel_id' => $vesselId,
                    'status' => 'loading', // or 'weighing_in'
                    'entry_at' => now(),

                    // Link to Commercial Orders
                    'sales_order_id' => $salesOrderId,
                    'shipment_order_id' => $shipmentOrderId,

                    // Snapshot Fields
                    'operator_name' => $validated['driver'],
                    'tractor_plate' => $validated['vehicle_plate'],
                    'trailer_plate' => $validated['trailer_plate'],
                    'unit_type' => $validated['vehicle_type'] ?? 'N/A',
                    'transport_company' => $validated['transport_line'],
                    'economic_number' => $validated['economic_number'] ?? null,
                    'bill_of_lading' => $validated['bill_of_lading'] ?? null,
                    'withdrawal_letter' => $validated['withdrawal_letter'] ?? null,
                    'reference' => $validated['reference'] ?? null,
                    'consignee' => $validated['consignee'] ?? null,
                    'destination' => $validated['destination'] ?? null,
                    'origin' => $validated['origin'] ?? null,
                    'exit_operator_id' => $exitOperatorId,
                    'vessel_operator_id' => $vesselOperatorId,
                    'vessel_operator_trip_id' => $vesselOperatorTripId,
                    'operation_type' => $isBurreo ? 'burreo' : 'scale',
                    'warehouse' => ($vessel && $vessel->is_external_warehouse) ? 'ALMACÉN CLIENTE' : null,
                    'observations' => $validated['observations'] ?? null,
                ]);

                $loadingOrderId = $order->id;

                // Create Ticket linked to this Loading Order
                WeightTicket::create([
                    'loading_order_id' => $loadingOrderId,
                    'shipment_order_id' => $shipmentOrderId, // Legacy redundancy, safe to keep or null
                    'weighmaster_id' => auth()->id(),
                    'ticket_number' => 'TK-' . $folio,
                    'tare_weight' => $validated['tare_weight'], // First Weight
                    'gross_weight' => 0,
                    'net_weight' => 0,
                    'weighing_status' => 'in_progress',
                    'weigh_in_at' => now(),
                    'container_type' => $validated['container_type'] ?? 'N/A',
                    'scale_id' => $scaleId,
                    'is_burreo' => $isBurreo,
                    // Full Support
                    'companion_shipment_order_id' => $validated['companion_shipment_order_id'] ?? null,
                    'full_part' => $validated['full_part'] ?? null,
                ]);

                // Si esta tara corresponde al 2do lote de una Orden de Embarque con destare parcial previo:
                // activar en APT / Estibadores el estado 'in_progress' para que desde la fila de la tabla puedan asignar el 2do lote/almacén
                if ($shipmentOrder) {
                    $rawSoPlan = $shipmentOrder->stowage_plan;
                    $soPlan = is_string($rawSoPlan) ? (json_decode($rawSoPlan, true) ?: []) : (is_array($rawSoPlan) ? $rawSoPlan : []);
                    if (($soPlan['second_lot_status'] ?? null) === 'pending_tare') {
                        $soPlan['second_lot_status'] = 'in_progress';
                        $soPlan['second_lot_tare_at'] = now()->toIso8601String();
                        $soPlan['second_lot_loading_order_id'] = $loadingOrderId;
                        $soPlan['second_lot_assigned'] = false;

                        $presUpper = strtoupper(trim((string) ($shipmentOrder->presentation ?? '')));
                        $isSoEnvasado = str_contains($presUpper, 'ENVAS') || str_contains($presUpper, 'SACO');

                        if ($isSoEnvasado) {
                            // Mantener intacta la nota de estiba, solo pedir asignación/confirmación del nuevo lote/almacén y permitir editar/reemplazar muestras antes de liberar
                            $soPlan['sampling_release_status'] = 'pending_release';
                            unset($soPlan['released_by'], $soPlan['released_user_id'], $soPlan['released_at']);
                        }

                        $shipmentOrder->update([
                            'status' => 'loading',
                            'loading_finished_at' => null,
                            'stowage_plan' => $soPlan,
                        ]);

                        $history = ShipmentProcessHistory::where('shipment_order_id', $shipmentOrder->id)->latest()->first();
                        if ($history) {
                            $rawHistPlan = $history->stowage_plan;
                            $histPlan = is_string($rawHistPlan) ? (json_decode($rawHistPlan, true) ?: []) : (is_array($rawHistPlan) ? $rawHistPlan : []);
                            $mergedHistPlan = array_merge($histPlan, $soPlan);
                            $history->update([
                                'status' => 'loading',
                                'finished_at' => null,
                                'stowage_plan' => $mergedHistPlan,
                            ]);
                        }
                    }
                }

                // Para órdenes de Amoniaco (que no pasan a Vigilancia al entrar), asegurar registro in_plant en AccessLog al tarar para permitir Salida (Paso 8)
                if ($shipmentOrder && $this->isAmmoniaOrder($shipmentOrder)) {
                    $hasInPlantLog = $shipmentOrder->accessLogs()
                        ->where('access_logs.status', 'in_plant')
                        ->whereNull('access_logs.exit_at')
                        ->exists();

                    if (!$hasInPlantLog) {
                        $opSubject = $exitOperatorId
                            ? \App\Models\ExitOperator::find($exitOperatorId)
                            : null;
                        if (!$opSubject && !empty($shipmentOrder->operator_name)) {
                            $opSubject = \App\Models\ExitOperator::firstOrCreate(
                                ['name' => $shipmentOrder->operator_name],
                                [
                                    'tractor_plate' => $shipmentOrder->tractor_plate ?? 'S/P',
                                    'trailer_plate' => $shipmentOrder->trailer_plate ?? 'S/P',
                                    'economic_number' => $shipmentOrder->economic_number ?? $shipmentOrder->unit_number ?? 'S/N',
                                    'transport_line' => $shipmentOrder->transport_company ?? 'N/A',
                                    'license' => $shipmentOrder->license_number ?? 'N/A',
                                    'status' => 'active',
                                ]
                            );
                        }
                        if ($opSubject) {
                            $existingOpLog = \App\Models\AccessLog::where('status', 'in_plant')
                                ->whereNull('exit_at')
                                ->where('subject_id', $opSubject->id)
                                ->where('subject_type', 'App\Models\ExitOperator')
                                ->latest('id')
                                ->first();

                            if ($existingOpLog) {
                                $existingOpLog->shipmentOrders()->syncWithoutDetaching([$shipmentOrder->id]);
                            } else {
                                $newLog = \App\Models\AccessLog::create([
                                    'subject_id' => $opSubject->id,
                                    'subject_type' => 'App\Models\ExitOperator',
                                    'status' => 'in_plant',
                                    'entry_at' => now(),
                                    'checklist_passed' => true,
                                    'user_id' => auth()->id(),
                                    'notes' => "Registro automático en planta al tarar (Proceso Amoniaco) - OE {$shipmentOrder->folio}",
                                ]);
                                $newLog->shipmentOrders()->sync([$shipmentOrder->id]);
                            }
                        }
                    }
                }
            });

            return redirect()->route('scale.index')->with('success', 'Entrada registrada correctamente.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Scale Entry Error: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Error al registrar entrada: ' . $e->getMessage()]);
        }
    }

    public function storeExit(Request $request)
    {
        $validated = $request->validate([
            'shipment_order_id' => 'required|exists:loading_orders,id', // Input is actually LoadingOrder ID
            'weight' => 'required|numeric|min:0',
            'lot_id' => 'nullable|exists:lots,id',
            'packaging_type' => 'nullable|string',
            'warehouse' => 'nullable|string',
            'observations' => 'nullable|string|max:1000',
            'reference' => 'nullable|string|max:255',
            'documenter_id' => 'nullable|exists:users,id',
            'scale_id' => 'nullable|integer',
            'continue_in_another_lot' => 'nullable|boolean',
        ]);

        $continueInAnotherLot = $request->boolean('continue_in_another_lot');

        try {
            DB::transaction(function () use ($validated, $continueInAnotherLot, $request) {
                // Find LoadingOrder (Unified Flow)
                $order = LoadingOrder::with(['weight_ticket', 'shipment_order'])->findOrFail($validated['shipment_order_id']);
                $ticket = $order->weight_ticket;

                if (!$ticket) {
                    throw new \Exception("Esta orden no tiene ticket de entrada.");
                }

                // VALIDATION: For Sales / Shipment Orders, block destare if not finalized in Shipment Process module or sampling incomplete
                if ($order->shipment_order_id && $order->shipment_order) {
                    // Candado estricto: Para producto envasado, requerir las muestras validadas y guardadas
                    $samplingCheck = $this->checkOrderSamplingValidation($order);
                    if ($samplingCheck['is_envasado'] && !$samplingCheck['is_completed']) {
                        $targetSamples = $samplingCheck['target_samples'] ?? 80;
                        throw new \Exception("ALERTA: Operación Bloqueada. La orden de embarque (" . ($order->shipment_order->folio ?? $order->folio) . ") no puede destarar hasta que se hayan validado y guardado las {$targetSamples} muestras de ensacadora (lleva " . $samplingCheck['samples_count'] . "/{$targetSamples}).");
                    }

                    $hasLoadedFinished = $this->isOrderReadyAfterLoadOrTranspaleo($order->shipment_order);
                    if (!$hasLoadedFinished) {
                        $modLabel = $this->isAmmoniaOrder($order->shipment_order)
                            ? 'Llenaderas (Producción)'
                            : 'Gestión de Proceso de Embarques';
                        throw new \Exception("ALERTA: Operación Bloqueada. La orden de embarque (" . ($order->shipment_order->folio ?? $order->folio) . ") no ha finalizado su proceso de carga en el módulo de {$modLabel}.");
                    }
                }

                // Validate Warehouse assignment if needed (mostly for Imports)
                $isVesselDischarge = $order->vessel_id && (
                    strtolower($order->vessel_operator_trip?->operation_type ?? '') === 'descarga' ||
                    strtolower($order->vessel?->service_type ?? '') === 'descarga' ||
                    strtolower($order->vessel?->operation_type ?? '') === 'descarga'
                );
                if (!$order->shipment_order_id && empty($order->warehouse) && !$isVesselDischarge) {
                    // Bypass for external warehouse vessels
                    if (!$order->vessel || !$order->vessel->is_external_warehouse) {
                        throw new \Exception("ALERTA: No se puede destarar sin haber asignado Almacén en el módulo APT.");
                    }
                }

                // Mandatory Dock Trip check for ANY vessel with Chief Foreman (MI -> Muelle -> MP)
                if ($order->vessel && $order->vessel->has_chief_foreman) {
                    if (!$order->vessel_operator_trip_id) {
                        throw new \Exception("ALERTA: Operación Bloqueada. Esta unidad no ha registrado su vuelta en muelle (Jefe de Cuadrilla).");
                    }
                }

                $firstWeight = $ticket->tare_weight;
                $secondWeight = $validated['weight'];
                $net = abs($secondWeight - $firstWeight);
                $netTons = $net >= 100 ? ($net / 1000) : $net;

                $isAmmoniaExit = $order->shipment_order ? $this->isAmmoniaOrder($order->shipment_order) : false;

                $assignedLotId = $isAmmoniaExit ? null : ($validated['lot_id'] ?? $order->shipment_order?->lot_id ?? $ticket->lot_id ?? null);

                // Determine Warehouse to update in LoadingOrder
                $finalWarehouse = $isAmmoniaExit ? null : ($order->warehouse ?? $order->shipment_order?->warehouse);
                if (!$isAmmoniaExit) {
                    if (!empty($validated['lot_id'])) {
                        $lot = \App\Models\Lot::find($validated['lot_id']);
                        if ($lot && $lot->warehouse) {
                            $finalWarehouse = $lot->warehouse;
                        }
                    } elseif (!empty($validated['warehouse'])) {
                        $finalWarehouse = $validated['warehouse'];
                    }

                    // Inventory Validation: Prevent destare if warehouse has insufficient or 0 stock
                    \App\Services\UreaStockService::validateAvailableStock($order, $finalWarehouse, $netTons);
                }

                $ticketUpdate = [
                    'gross_weight' => $secondWeight,
                    'net_weight' => $net,
                    'weighing_status' => 'completed',
                    'weigh_out_at' => now(),
                    'lot_id' => $assignedLotId,
                    'packaging_type' => $isAmmoniaExit ? null : ($validated['packaging_type'] ?? null),
                    'weighmaster_id' => auth()->id(),
                    'documenter_id' => $validated['documenter_id'] ?? null,
                ];

                if (!empty($validated['scale_id'])) {
                    $ticketUpdate['scale_id'] = $validated['scale_id'];
                } elseif ($request->cookie('selected_scale_id')) {
                    $ticketUpdate['scale_id'] = (int) $request->cookie('selected_scale_id');
                }

                // Update Ticket
                $ticket->update($ticketUpdate);

                // Update Order Status and Warehouse
                // Ensure reference is updated for Special Vessels
                $updateData = [
                    'status' => 'completed',
                    'destare_status' => 'completed',
                    'warehouse' => $finalWarehouse,
                    'observations' => $validated['observations'] ?? $order->observations,
                ];

                // If reference is provided and is not 'N/A' (or if we have the special flags), update it
                if (!empty($validated['reference'])) {
                    $updateData['reference'] = $validated['reference'];
                }

                $order->update($updateData);

                // Manejo de Orden de Embarque con 1er Destare Parcial (Continuar en otro lote) o 2do Destare Final
                if ($order->shipment_order_id && $order->shipment_order) {
                    $so = $order->shipment_order;
                    $rawSoPlan = $so->stowage_plan;
                    $soPlan = is_string($rawSoPlan) ? (json_decode($rawSoPlan, true) ?: []) : (is_array($rawSoPlan) ? $rawSoPlan : []);
                    $history = ShipmentProcessHistory::where('shipment_order_id', $so->id)->latest()->first();

                    $progTonsTotal = (float) ($so->programmed_tons ?: 0);
                    if ($progTonsTotal <= 0 && (float) ($so->programmed_weight ?? 0) > 0) {
                        $pw = (float) $so->programmed_weight;
                        $progTonsTotal = $pw >= 100 ? ($pw / 1000) : $pw;
                    }

                    $isAlreadySecondLot = !empty($soPlan['second_lot_status']) && in_array($soPlan['second_lot_status'], ['in_progress', 'lot_assigned'], true);
                    $currentRound = (int) ($soPlan['split_lot_round'] ?? ($isAlreadySecondLot ? 2 : 1));
                    $soPresUpper = strtoupper(trim((string) ($so->presentation ?? 'GRANEL')));
                    $isSoGranel = $soPresUpper === 'GRANEL';

                    if ($continueInAnotherLot && !$isAlreadySecondLot && ($isSoGranel || ($progTonsTotal > 0 && $netTons < $progTonsTotal))) {
                        // 1er Destare Parcial -> Habilita 2do Lote / 2da Tara
                        $remainingTons = $progTonsTotal > $netTons ? round($progTonsTotal - $netTons, 3) : round($progTonsTotal, 3);
                        $firstLotObj = $assignedLotId ? \App\Models\Lot::find($assignedLotId) : $so->lot;

                        $soPlan['second_lot_status'] = 'pending_tare';
                        $soPlan['split_lot_round'] = 2;
                        $soPlan['first_loading_order_id'] = $order->id;
                        $soPlan['first_ticket_id'] = $ticket->id;
                        $soPlan['first_ticket_number'] = $ticket->ticket_number;
                        $soPlan['first_ticket_net_tons'] = round($netTons, 3);
                        $soPlan['first_ticket_net_kg'] = round($net, 2);
                        $soPlan['first_lot_id'] = $assignedLotId;
                        $soPlan['first_lot_folio'] = $firstLotObj?->folio ?? null;
                        $soPlan['first_warehouse'] = $finalWarehouse;
                        $soPlan['original_programmed_tons'] = $progTonsTotal;
                        $soPlan['remaining_programmed_tons'] = $remainingTons;
                        $soPlan['second_lot_assigned'] = false;

                        $so->update([
                            'status' => 'loading',
                            'loading_finished_at' => null,
                            'stowage_plan' => $soPlan,
                        ]);

                        if ($history) {
                            $rawHPlan = $history->stowage_plan;
                            $hPlan = is_string($rawHPlan) ? (json_decode($rawHPlan, true) ?: []) : (is_array($rawHPlan) ? $rawHPlan : []);
                            $history->update([
                                'status' => 'loading',
                                'finished_at' => null,
                                'stowage_plan' => array_merge($hPlan, $soPlan),
                            ]);
                        }
                    } elseif ($continueInAnotherLot && $isAlreadySecondLot && $currentRound === 2) {
                        // 2do Destare Parcial -> Habilita 3er Lote / 3ra Tara
                        $firstNet = (float) ($soPlan['first_ticket_net_tons'] ?? 0);
                        $accumulatedTons = round($firstNet + $netTons, 3);
                        $remainingAfterSecond = round(max(0.01, $progTonsTotal - $accumulatedTons), 3);
                        $secondLotObj = $assignedLotId ? \App\Models\Lot::find($assignedLotId) : $so->lot;

                        $soPlan['second_lot_status'] = 'pending_tare';
                        $soPlan['split_lot_round'] = 3;
                        $soPlan['second_loading_order_id'] = $order->id;
                        $soPlan['second_ticket_id'] = $ticket->id;
                        $soPlan['second_ticket_number'] = $ticket->ticket_number;
                        $soPlan['second_ticket_net_tons'] = round($netTons, 3);
                        $soPlan['second_ticket_net_kg'] = round($net, 2);
                        $soPlan['second_lot_id'] = $assignedLotId;
                        $soPlan['second_lot_folio'] = $secondLotObj?->folio ?? ($soPlan['second_lot_folio'] ?? null);
                        $soPlan['second_warehouse'] = $finalWarehouse ?: ($soPlan['second_warehouse'] ?? null);
                        $soPlan['remaining_programmed_tons'] = $remainingAfterSecond;
                        $soPlan['second_lot_assigned'] = false;

                        $so->update([
                            'status' => 'loading',
                            'loading_finished_at' => null,
                            'stowage_plan' => $soPlan,
                        ]);

                        if ($history) {
                            $rawHPlan = $history->stowage_plan;
                            $hPlan = is_string($rawHPlan) ? (json_decode($rawHPlan, true) ?: []) : (is_array($rawHPlan) ? $rawHPlan : []);
                            $history->update([
                                'status' => 'loading',
                                'finished_at' => null,
                                'stowage_plan' => array_merge($hPlan, $soPlan),
                            ]);
                        }
                    } elseif ($isAlreadySecondLot) {
                        $soPlan['second_lot_status'] = 'completed';
                        if ($currentRound >= 3) {
                            $thirdLotObj = $assignedLotId ? \App\Models\Lot::find($assignedLotId) : $so->lot;
                            $soPlan['third_ticket_id'] = $ticket->id;
                            $soPlan['third_ticket_number'] = $ticket->ticket_number;
                            $soPlan['third_ticket_net_tons'] = round($netTons, 3);
                            $soPlan['third_ticket_net_kg'] = round($net, 2);
                            $soPlan['third_lot_id'] = $assignedLotId;
                            $soPlan['third_lot_folio'] = $thirdLotObj?->folio ?? ($soPlan['third_lot_folio'] ?? null);
                            $soPlan['third_warehouse'] = $finalWarehouse ?: ($soPlan['third_warehouse'] ?? null);
                        } else {
                            $secondLotObj = $assignedLotId ? \App\Models\Lot::find($assignedLotId) : $so->lot;
                            $soPlan['second_ticket_id'] = $ticket->id;
                            $soPlan['second_ticket_number'] = $ticket->ticket_number;
                            $soPlan['second_ticket_net_tons'] = round($netTons, 3);
                            $soPlan['second_ticket_net_kg'] = round($net, 2);
                            $soPlan['second_lot_id'] = $assignedLotId;
                            $soPlan['second_lot_folio'] = $secondLotObj?->folio ?? ($soPlan['second_lot_folio'] ?? null);
                            $soPlan['second_warehouse'] = $finalWarehouse ?: ($soPlan['second_warehouse'] ?? null);
                        }

                        $so->update([
                            'status' => 'completed',
                            'warehouse' => $finalWarehouse ?: $so->warehouse,
                            'lot_id' => $assignedLotId ?: $so->lot_id,
                            'stowage_plan' => $soPlan,
                        ]);

                        if ($history) {
                            $rawHPlan = $history->stowage_plan;
                            $hPlan = is_string($rawHPlan) ? (json_decode($rawHPlan, true) ?: []) : (is_array($rawHPlan) ? $rawHPlan : []);
                            $history->update([
                                'status' => 'completed',
                                'warehouse' => $finalWarehouse ?: $history->warehouse,
                                'lot_id' => $assignedLotId ?: $history->lot_id,
                                'stowage_plan' => array_merge($hPlan, $soPlan),
                            ]);
                        }
                    }
                }


                // Mark linked trip as completed if applicable
                if ($order->vessel_operator_trip_id) {
                    \App\Models\VesselOperatorTrip::where('id', $order->vessel_operator_trip_id)->update(['status' => 'completed']);
                }

                // Sync Sales Order if linked
                if ($order->sales_order_id) {
                    $order->sales_order?->syncLoadedQuantity();
                } elseif ($order->shipment_order && $order->shipment_order->sales_order_id) {
                    $order->shipment_order->sales_order?->syncLoadedQuantity();
                }

                // Sincronizar Asignación de Operador - Cliente al destarar
                // Actualiza el TM real destarado y marca como completado para que no se duplique la resta
                $linkedSalesOrderId = $order->sales_order_id ?? $order->shipment_order?->sales_order_id;
                if ($linkedSalesOrderId && $netTons > 0) {
                    $targetOperatorId = $order->exit_operator_id;
                    if (!$targetOperatorId && !empty($order->operator_name)) {
                        $targetOperatorId = \App\Models\ExitOperator::where('name', $order->operator_name)->value('id');
                    }
                    if (!$targetOperatorId && !empty($order->driver?->name)) {
                        $targetOperatorId = \App\Models\ExitOperator::where('name', $order->driver->name)->value('id');
                    }
                    if (!$targetOperatorId && !empty($order->shipment_order?->operator_name)) {
                        $targetOperatorId = \App\Models\ExitOperator::where('name', $order->shipment_order->operator_name)->value('id');
                    }
                    if (!$targetOperatorId) {
                        $cleanPlate = preg_replace('/[^A-Za-z0-9]/', '', $order->tractor_plate ?? $order->shipment_order?->tractor_plate ?? '');
                        if (!empty($cleanPlate)) {
                            $targetOperatorId = \App\Models\ExitOperator::whereRaw("REPLACE(REPLACE(tractor_plate, '-', ''), ' ', '') = ?", [$cleanPlate])->latest()->value('id');
                        }
                    }
                    if ($targetOperatorId && !$order->exit_operator_id) {
                        $order->update(['exit_operator_id' => $targetOperatorId]);
                    }

                    $assignmentQuery = \App\Models\ClientOperatorAssignment::where('sales_order_id', $linkedSalesOrderId)
                        ->where(function ($q) use ($order) {
                            $q->whereNull('destare_status')
                              ->orWhere('destare_status', 'pending')
                              ->orWhere('loading_order_id', $order->id);
                        });

                    if ($targetOperatorId) {
                        $assignmentQuery->where('operator_id', $targetOperatorId);
                    }

                    $assignment = $assignmentQuery->orderBy('created_at', 'asc')->first();

                    if ($assignment) {
                        $presUpper = strtoupper(trim($assignment->presentation ?? $order->shipment_order?->presentation ?? $order->presentation ?? ''));
                        $isEnvasado = str_contains($presUpper, 'ENVAS') || str_contains($presUpper, 'SACO');

                        $rawSoPlanForAsg = $order->shipment_order?->stowage_plan;
                        $soPlanForAsg = is_string($rawSoPlanForAsg) ? (json_decode($rawSoPlanForAsg, true) ?: []) : (is_array($rawSoPlanForAsg) ? $rawSoPlanForAsg : []);
                        $isPartialFirstExit = (($soPlanForAsg['second_lot_status'] ?? null) === 'pending_tare');
                        $isSecondLotFinalExit = (($soPlanForAsg['second_lot_status'] ?? null) === 'completed');
                        $firstNetForAsg = isset($soPlanForAsg['first_ticket_net_tons']) ? (float) $soPlanForAsg['first_ticket_net_tons'] : 0.0;
                        $secondNetForAsg = isset($soPlanForAsg['second_ticket_net_tons']) ? (float) $soPlanForAsg['second_ticket_net_tons'] : 0.0;
                        $splitRoundForAsg = (int) ($soPlanForAsg['split_lot_round'] ?? 2);
                        $accumulatedSoFar = $splitRoundForAsg >= 3
                            ? round($firstNetForAsg + $secondNetForAsg + ($isSecondLotFinalExit ? $netTons : 0), 2)
                            : round($firstNetForAsg + ($isSecondLotFinalExit ? $netTons : 0), 2);
                        $totalRealTons = ($isSecondLotFinalExit || $isPartialFirstExit) ? $accumulatedSoFar : $netTons;

                        $finalAssignmentTm = $isEnvasado ? (float) ($assignment->original_tm ?? $assignment->tm) : $totalRealTons;

                        $assignment->update([
                            'original_tm' => $assignment->original_tm ?? $assignment->tm,
                            'tm' => $finalAssignmentTm,
                            'destared_tm' => $isEnvasado ? ($isPartialFirstExit ? $accumulatedSoFar : $finalAssignmentTm) : $totalRealTons,
                            'destare_status' => $isPartialFirstExit ? 'pending' : 'completed',
                            'destared_at' => now(),
                            'loading_order_id' => $order->id,
                        ]);

                        // Re-sincronizar orden de venta para reflejar la asignación destarada
                        if ($order->sales_order_id) {
                            $order->sales_order?->syncLoadedQuantity();
                        } elseif ($order->shipment_order && $order->shipment_order->sales_order_id) {
                            $order->shipment_order->sales_order?->syncLoadedQuantity();
                        }
                    }
                }


                // Automatic Burreo Unit Average Recalculation & Application
                if ($order->vessel_id && ($order->vessel?->apt_operation_type === 'burreo' || $order->operation_type === 'burreo' || $ticket->is_burreo)) {
                    if (!empty($order->unit_type)) {
                        \App\Services\BurreoWeightService::applyUnitAverage($order->vessel_id, $order->unit_type);
                    }
                }

                // Automatic Registration in Daily Reception for Vessel Scale Entries (Urea Importada)
                if ($order->vessel_id && $netTons > 0) {
                    $vessel = $order->vessel;
                    $prodType = \App\Services\UreaStockService::resolveProductType($order->product?->name ?? $vessel?->product?->name ?? $vessel?->name);

                    if (!$prodType || $prodType === 'importada') {
                        $targetWh = $finalWarehouse ?: ($order->warehouse ?: 'Almacen 1');
                        $targetCubicle = $order->cubicle ?: null;
                        $vesselName = $vessel?->name ?? 'BUQUE / MUELLE';
                        $ticketNumber = $ticket->ticket_number;

                        $alreadyExists = \App\Models\UreaDailyProduction::importada()
                            ->where(function ($q) use ($ticketNumber, $order) {
                                $q->where('notes', 'like', "%Ticket: {$ticketNumber}%")
                                  ->orWhere('notes', 'like', "%Folio: {$order->folio}%");
                            })
                            ->exists();

                        if (!$alreadyExists) {
                            \App\Models\UreaDailyProduction::create([
                                'date' => now()->format('Y-m-d'),
                                'shift' => 'Turno 1',
                                'warehouse' => $targetWh,
                                'cubicle' => $targetCubicle,
                                'plant_origin' => $vesselName,
                                'product_type' => 'importada',
                                'packaging' => 'Granel',
                                'quantity_tons' => round($netTons, 3),
                                'sacks_count' => 0,
                                'lot_folio' => null,
                                'supervisor_name' => auth()->user()?->name ?? 'Báscula',
                                'notes' => "Entrada por Báscula - Ticket: {$ticketNumber} | Buque: {$vesselName} | Chofer: {$order->operator_name} ({$order->tractor_plate})",
                                'user_id' => auth()->id(),
                            ]);
                        }
                    } elseif ($prodType === 'dap') {
                        $targetWh = $finalWarehouse ?: ($order->warehouse ?: 'Almacen 1');
                        $targetCubicle = $order->cubicle ?: null;
                        $vesselName = $vessel?->name ?? 'BUQUE / MUELLE';
                        $ticketNumber = $ticket->ticket_number;

                        $alreadyExists = \App\Models\UreaDailyProduction::dap()
                            ->where(function ($q) use ($ticketNumber, $order) {
                                $q->where('notes', 'like', "%Ticket: {$ticketNumber}%")
                                  ->orWhere('notes', 'like', "%Folio: {$order->folio}%");
                            })
                            ->exists();

                        if (!$alreadyExists) {
                            \App\Models\UreaDailyProduction::create([
                                'date' => now()->format('Y-m-d'),
                                'shift' => 'Turno 1',
                                'warehouse' => $targetWh,
                                'cubicle' => $targetCubicle,
                                'plant_origin' => $vesselName,
                                'product_type' => 'dap',
                                'packaging' => 'Granel',
                                'quantity_tons' => round($netTons, 3),
                                'sacks_count' => 0,
                                'lot_folio' => null,
                                'supervisor_name' => auth()->user()?->name ?? 'Báscula',
                                'notes' => "Entrada por Báscula - Ticket: {$ticketNumber} | Buque: {$vesselName} | Chofer: {$order->operator_name} ({$order->tractor_plate})",
                                'user_id' => auth()->id(),
                            ]);
                        }
                    }
                }
            });

            return redirect()->route('scale.ticket.print', ['id' => $validated['shipment_order_id']])->with('success', 'Salida registrada correctamente.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Scale Exit Error: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Error al registrar salida: ' . $e->getMessage()]);
        }
    }

    public function printTicket($id)
    {
        $order = LoadingOrder::with([
            'client',
            'product',
            'driver',
            'vehicle',
            'transporter',
            'weight_ticket.weighmaster',
            'weight_ticket.documenter',
            'weight_ticket.lot',
            'vessel.client',
            'vessel.product',
            'shipment_order.client',
            'shipment_order.product',
            'shipment_order.creator',
            'shipment_order.lot',
            'vessel_operator.creator',
            'sales_order',
            'shipment_order.sales_order'
        ])->findOrFail($id);

        $ticket = $order->weight_ticket;

        if (!$ticket) {
            return back()->withErrors(['error' => 'Ticket no encontrado.']);
        }

        // Format dates
        $entryDate = $transactionEntryDate = \Carbon\Carbon::parse($ticket->weigh_in_at ?? $order->entry_at);
        $exitDate = \Carbon\Carbon::parse($ticket->weigh_out_at ?? now());
        $operativeDate = OperationalTimeHelper::getOperativeDate($exitDate);

        // Robust Sale detection
        $isSale = empty($order->vessel_id) && !empty($order->shipment_order_id);

        // Map Data
        $clientName = $order->client_name ?? ($order->client->name ?? 'N/A');
        // Product Logic with Vessel fallback
        $productName = is_string($order->product) ? $order->product : ($order->product->name ?? 'N/A');
        if ($productName === 'N/A' && !empty($order->vessel->product)) {
            $productName = $order->vessel->product->name;
        }

        $programmedWeight = 0;

        // Sales Specific Overrides (Eager loaded via $order->shipment_order)
        if ($isSale) {
            $clientName = $order->shipment_order?->client?->business_name ?? ($order->shipment_order?->client?->name ?? $clientName);
            $productName = $order->shipment_order?->product?->name ?? ($order->shipment_order?->product ?? $productName);
            $programmedWeight = $order->shipment_order?->programmed_tons ?? 0;

            $rawSoPlanPrint = $order->shipment_order?->stowage_plan;
            $soPlanPrint = is_string($rawSoPlanPrint) ? (json_decode($rawSoPlanPrint, true) ?: []) : (is_array($rawSoPlanPrint) ? $rawSoPlanPrint : []);
            $isThirdTicketOfOrder = !empty($soPlanPrint['third_ticket_id']) && (int) $soPlanPrint['third_ticket_id'] === (int) $ticket->id;
            $isSecondTicketOfOrder = !empty($soPlanPrint['second_ticket_id']) && (int) $soPlanPrint['second_ticket_id'] === (int) $ticket->id;
            if (!$isSecondTicketOfOrder && !$isThirdTicketOfOrder && !empty($soPlanPrint['first_ticket_id']) && (int) $soPlanPrint['first_ticket_id'] !== (int) $ticket->id) {
                $isSecondTicketOfOrder = true;
            }
            if ($isThirdTicketOfOrder && isset($soPlanPrint['remaining_programmed_tons']) && (float) $soPlanPrint['remaining_programmed_tons'] > 0) {
                $programmedWeight = (float) $soPlanPrint['remaining_programmed_tons'];
            } elseif ($isSecondTicketOfOrder) {
                $origProg = (float) ($soPlanPrint['original_programmed_tons'] ?? $programmedWeight);
                $firstNet = (float) ($soPlanPrint['first_ticket_net_tons'] ?? 0);
                if ($origProg > 0 && $firstNet > 0 && $origProg > $firstNet) {
                    $programmedWeight = round($origProg - $firstNet, 3);
                } elseif (isset($soPlanPrint['remaining_programmed_tons']) && (float) $soPlanPrint['remaining_programmed_tons'] > 0) {
                    $programmedWeight = (float) $soPlanPrint['remaining_programmed_tons'];
                }
            }
        } else {
            // Vessel Fallback
            $clientName = $order->vessel->client->name ?? $clientName;
        }

        // Observations Logic
        $observations = $order->observations ?? '';
        if (!$isSale && $order->vessel) {
            $observations = 'DESCARGA DE BARCO ' . $order->vessel->name . ' ' . $observations;
        }

        // Full Unit Part (Primera Parte / Segunda Parte) from Tara
        $fullPart = $ticket->full_part ?? ($order->full_part ?? ($order->shipment_order?->full_part ?? null));
        $fullPartText = '';
        if (!empty($fullPart)) {
            $fpLower = strtolower(trim($fullPart));
            if ($fpLower === 'primera') {
                $fullPartText = 'PRIMERA PARTE';
            } elseif ($fpLower === 'segunda') {
                $fullPartText = 'SEGUNDA PARTE';
            } else {
                $fullPartText = strtoupper($fullPart);
            }
        }

        if ($fullPartText) {
            $cleanObs = trim(str_ireplace(['primera parte', 'segunda parte'], '', $observations), " -,\t\n\r\0\x0B");
            $observations = $cleanObs ? "{$fullPartText} - {$cleanObs}" : $fullPartText;
        }

        // Lot Observations Logic
        $lot = $ticket->lot ?? $order->shipment_order?->lot ?? null;
        if (!$lot) {
            $lotId = $ticket->lot_id ?? $order->shipment_order?->lot_id ?? null;
            if ($lotId) {
                $lot = \App\Models\Lot::find($lotId);
            }
        }

        $lotObservations = trim($lot?->observations ?? '');
        if ($lotObservations !== '') {
            $currentObs = trim($observations);
            if ($currentObs !== '') {
                if (!str_contains(mb_strtoupper($currentObs, 'UTF-8'), mb_strtoupper($lotObservations, 'UTF-8'))) {
                    $observations = "{$currentObs} - {$lotObservations}";
                }
            } else {
                $observations = $lotObservations;
            }
        }

        // Destination Logic
        $destination = trim(($order->warehouse ?? '') . ($order->cubicle && $order->cubicle !== 'N/A' ? " - Cubículo {$order->cubicle}" : '')) ?: 'N/A';
        if ($isSale) {
            $dest = $order->shipment_order?->shipment_destination?->name ?? ($order->shipment_order?->destination ?? ($order->destination ?? 'N/A'));
            $state = $order->shipment_order?->state ?? '';
            $destination = $state ? "$dest, $state" : $dest;
        }

        // Economic Number Logic
        $economicNumber = $order->economic_number ?? 'N/A';

        $isSpecialVesselWorkflow = (!$isSale && $order->vessel && $order->vessel->has_chief_foreman && $order->vessel->is_external_warehouse);

        $data = [
            'folio' => $order->folio,
            'ticket_number' => $ticket->ticket_number,
            'date' => \Carbon\Carbon::parse($operativeDate)->format('d/m/Y'),
            'time' => $exitDate->format('H:i:s'),

            'reference' => $isSpecialVesselWorkflow ? 'N/A' : ($isSale ? ($order->shipment_order?->folio ?? ($order->reference ?? 'N/A')) : ($order->reference ?? 'N/A')),
            'operation' => $isSale ? 'SALIDA' : 'DESCARGA',
            'scale_number' => $ticket->scale_id ?? 2,
            'product' => $productName,
            'presentation' => $isSale
                ? (($order->shipment_order?->presentation ?? 'N/A') . (($order->shipment_order?->presentation ?? '') === 'ENVASADO' && $order->shipment_order?->sacks_count ? ' ' . $order->shipment_order->sacks_count : ''))
                : 'N/A', // Remove GRANEL/ENVASADO for Barcos

            // Weights
            'entry_weight' => $ticket->tare_weight,
            'exit_weight' => $ticket->gross_weight,
            'gross_weight' => max($ticket->tare_weight, $ticket->gross_weight),
            'tare_weight' => min($ticket->tare_weight, $ticket->gross_weight),
            'net_weight' => $ticket->net_weight,
            'programmed_weight' => number_format($programmedWeight, 2),

            'client' => $clientName,
            'sale_order' => $order->sale_order_folio,
            'sale_order_reference' => $order->customer_reference,
            'withdrawal_letter' => $order->bill_of_lading ?? ($order->withdrawal_letter ?? 'N/A'),

            'driver' => $isSale && $order->shipment_order
                ? ($order->shipment_order->operator_name ?? $order->operator_name ?? 'N/A')
                : ($order->operator_name ?? 'N/A'),
            'tractor_plate' => $isSale && $order->shipment_order
                ? ($order->shipment_order->tractor_plate ?? $order->tractor_plate ?? 'N/A')
                : ($order->tractor_plate ?? 'N/A'),
            'trailer_plate' => $isSale && $order->shipment_order
                ? ($order->shipment_order->trailer_plate ?? $order->trailer_plate ?? 'N/A')
                : ($order->trailer_plate ?? 'N/A'),
            'economic_number' => $economicNumber,
            'full_part' => $fullPartText,

            // Special logic: The "Reference" captured during destare becomes the "Destination" on the ticket
            'destination' => $isSpecialVesselWorkflow ? ($ticket->reference ?? ($order->reference ?? 'N/A')) : $destination,

            'transporter' => $order->transport_company ?? ($order->transporter->name ?? 'N/A'),
            'consignee' => $order->consignee ?? 'N/A',

            'observations' => trim($observations),

            'entry_at' => $entryDate->format('d/m/Y H:i'),
            'exit_at' => $exitDate->format('d/m/Y H:i'),

            'weighmaster' => $ticket->weighmaster?->name ?? 'BASCULA',
            'documenter' => $ticket->documenter?->name ?? ($isSale
                ? ($order->shipment_order?->creator?->name ?? 'DOCUMENTACIÓN')
                : ($order->vessel_operator?->creator?->name ?? 'DOCUMENTACIÓN')),
            'is_vessel' => !$isSale,
            'status' => $ticket->weighing_status,
        ];

        return Inertia::render('Scale/Ticket', [
            'ticket' => $data
        ]);
    }

    public function reopenTicket($id)
    {
        try {
            DB::transaction(function () use ($id) {
                $ticket = WeightTicket::findOrFail($id);
                $order = $ticket->loadingOrder;

                // 1. Determine new weighing status based on weights
                // If it has gross weight, it was completed
                $newStatus = ($ticket->gross_weight > 0) ? 'completed' : 'in_progress';

                // 2. Mark ticket as re-opened
                $ticket->update(['weighing_status' => $newStatus]);

                // 3. Sync Loading Order status
                if ($order) {
                    $orderStatus = ($newStatus === 'completed') ? 'completed' : 'weighing_out';
                    $order->update([
                        'status' => $orderStatus,
                        'destare_status' => ($ticket->tare_weight > 0) ? 'completed' : 'pending'
                    ]);

                    // Sync Sales Order if linked
                    if ($order->sales_order_id) {
                        $order->sales_order?->syncLoadedQuantity();
                    }
                }
            });

            return redirect()->back()->with('success', 'Ticket re-abierto correctamente.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error reopening ticket: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Error al re-abrir ticket: ' . $e->getMessage()]);
        }
    }

    public function getBurreoAverages(Request $request)
    {
        $vesselId = $request->query('vessel_id');
        if ($vesselId) {
            $stats = \App\Services\BurreoWeightService::getVesselBurreoStats($vesselId);
            return response()->json($stats);
        }

        $burreoVessels = Vessel::with(['client', 'product'])
            ->where('status', 'active')
            ->where('apt_operation_type', 'burreo')
            ->orderBy('created_at', 'desc')
            ->get();

        $stats = [];
        foreach ($burreoVessels as $bv) {
            $stats[] = \App\Services\BurreoWeightService::getVesselBurreoStats($bv->id);
        }

        return response()->json($stats);
    }

    public function applyBurreoAverages(Request $request)
    {
        $validated = $request->validate([
            'vessel_id' => 'required|exists:vessels,id',
            'unit_type' => 'nullable|string',
        ]);

        if (!empty($validated['unit_type'])) {
            $res = \App\Services\BurreoWeightService::applyUnitAverage($validated['vessel_id'], $validated['unit_type']);
        } else {
            $res = \App\Services\BurreoWeightService::calculateAndApplyAll($validated['vessel_id']);
        }

        return response()->json($res);
    }

    /**
     * Check if an order requires 80 sampling records (Envasado) and if they are fully validated and saved.
     */
    private function checkOrderSamplingValidation($loadingOrder): array
    {
        $shipmentOrder = $loadingOrder->shipment_order ?? null;
        if (!$shipmentOrder && $loadingOrder->shipment_order_id) {
            $shipmentOrder = \App\Models\ShipmentOrder::find($loadingOrder->shipment_order_id);
        }

        if (!$shipmentOrder) {
            return [
                'is_envasado' => false,
                'is_completed' => true,
                'samples_count' => 0,
                'target_samples' => 80,
            ];
        }

        $tons = (float) ($shipmentOrder->programmed_tons ?: 0);
        if ($tons <= 0 && (float) ($shipmentOrder->programmed_weight ?? 0) > 0) {
            $w = (float) $shipmentOrder->programmed_weight;
            $tons = $w > 200 ? ($w / 1000.0) : $w;
        }
        $targetPerEnsacadora = 40;
        if ($tons > 0) {
            $perEnsacadora = (int) (2 * ceil((($tons * 40.0) / 36.0) / 2.0));
            $targetPerEnsacadora = max(2, min(40, $perEnsacadora));
        }
        $targetSamples = $targetPerEnsacadora * 2;

        $history = \App\Models\ShipmentProcessHistory::where('shipment_order_id', $shipmentOrder->id)
            ->latest()
            ->first();

        // Check if order is Envasado
        $presentation = strtoupper($shipmentOrder->presentation ?? $loadingOrder->presentation ?? '');
        $productText = strtoupper(
            ($shipmentOrder->product ?? '') . ' ' .
            ($loadingOrder->product?->name ?? '') . ' ' .
            ($shipmentOrder->items?->first()?->product?->name ?? '') . ' ' .
            ($history?->product_text ?? '')
        );

        $isEnvasado = str_contains($presentation, 'ENVAS') ||
                      str_contains($presentation, 'SACO') ||
                      str_contains($productText, 'ENVAS') ||
                      str_contains($productText, 'SACO') ||
                      str_contains($productText, '25KG') ||
                      str_contains($productText, '50KG') ||
                      str_contains($productText, '25 KG') ||
                      str_contains($productText, '50 KG') ||
                      (!empty($shipmentOrder->stowage_count) && (int)$shipmentOrder->stowage_count > 0) ||
                      ($history && !empty($history->stowage_count) && (int)$history->stowage_count > 0) ||
                      (!empty($shipmentOrder->sacks_count) && (int)$shipmentOrder->sacks_count > 0);

        if (!$isEnvasado) {
            return [
                'is_envasado' => false,
                'is_completed' => true,
                'samples_count' => 0,
                'target_samples' => $targetSamples,
            ];
        }

        // It is Envasado: check samples count per ensacadora and saved completion
        $samples = $shipmentOrder->samples ?? [];
        if (empty($samples) && $history) {
            $samples = $history->samples ?? [];
        }
        if (is_string($samples)) {
            $samples = json_decode($samples, true) ?: [];
        }
        if ($history && is_array($history->samples) && count($history->samples) > (is_array($samples) ? count($samples) : 0)) {
            $samples = $history->samples;
        }
        $samples = is_array($samples) ? $samples : [];
        $samplesCount = count($samples);
        $env1Count = 0;
        $env2Count = 0;
        foreach ($samples as $s) {
            if (!is_array($s)) continue;
            $env = (int) ($s['ensacadora'] ?? $s['envasadora'] ?? 1);
            if ($env === 2) {
                $env2Count++;
            } else {
                $env1Count++;
            }
        }

        $isBlocked = (bool) ($history?->is_sampling_blocked ?? $shipmentOrder->is_sampling_blocked ?? false);
        $isSavedAndCompleted = !$isBlocked && (
            ($shipmentOrder->sampling_status === 'completed' && !empty($shipmentOrder->sampling_completed_at)) ||
            ($history && $history->sampling_status === 'completed' && !empty($history->sampling_completed_at))
        );

        $isCompleted = ($env1Count >= $targetPerEnsacadora) && ($env2Count >= $targetPerEnsacadora) && $isSavedAndCompleted;

        return [
            'is_envasado' => true,
            'is_completed' => $isCompleted,
            'samples_count' => $samplesCount,
            'target_samples' => $targetSamples,
            'target_per_ensacadora' => $targetPerEnsacadora,
            'env1_count' => $env1Count,
            'env2_count' => $env2Count,
        ];
    }

    /**
     * Transpaleo: View for transferring Envasado samples from one ShipmentOrder to another compatible ShipmentOrder.
     */
    public function transpaleoIndex(Request $request)
    {
        $scaleId = (int) ($request->input('scale_id') ?: $request->cookie('selected_scale_id', 1));

        $orders = \App\Models\ShipmentOrder::with([
            'client',
            'items.product',
            'loadingOrders.weight_ticket',
            'weight_ticket',
        ])
            ->whereRaw("UPPER(COALESCE(presentation, '')) LIKE '%ENVAS%'")
            ->whereNull('transpaleo_to_order_id')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('created_at')
            ->limit(250)
            ->get();

        $sourceOrders = [];
        foreach ($orders as $order) {
            $history = \App\Models\ShipmentProcessHistory::where('shipment_order_id', $order->id)
                ->latest()
                ->first();

            $samples = $this->resolveOrderSamples($order, $history);
            $isSamplingCompleted = (
                ($order->sampling_status === 'completed' && !empty($order->sampling_completed_at)) ||
                ($history && $history->sampling_status === 'completed' && !empty($history->sampling_completed_at))
            ) && count($samples) > 0;

            if (!$isSamplingCompleted || !$this->isSourceSamplingApproved($order, $history)) {
                continue;
            }

            $specs = $this->extractEnvasadoSpecs($order);
            $hasPendingTicket = $this->orderHasInProgressTicket($order);
            $hasCompletedTicket = $this->orderHasCompletedTicket($order);

            $sourceOrders[] = [
                'id' => $order->id,
                'folio' => $order->folio,
                'client_name' => $order->client?->name ?? $order->client_name ?? 'N/A',
                'operator_name' => $order->operator_name ?? 'N/A',
                'plates' => trim(($order->tractor_plate ?? '') . ' / ' . ($order->trailer_plate ?? ''), ' /'),
                'product' => $specs['raw_product'],
                'base_product' => $specs['base_product'],
                'bag_size' => $specs['bag_size'] ?: 'N/A',
                'bag_type' => $specs['bag_type'] ?: 'SIN TIPO',
                'sacks_count' => $specs['display_sacks_count'],
                'programmed_tons' => $specs['programmed_tons'],
                'samples_count' => count($samples),
                'sampling_avg' => $history?->sampling_avg ?? $order->sampling_avg,
                'has_pending_ticket' => $hasPendingTicket,
                'has_completed_ticket' => $hasCompletedTicket,
                'scale_state_label' => $hasCompletedTicket
                    ? 'Ya destarada'
                    : ($hasPendingTicket ? 'En planta (sin destarar)' : 'Sin ticket activo'),
                'created_at' => $order->created_at?->format('d/m/Y H:i'),
            ];
        }

        return Inertia::render('Scale/Transpaleo', [
            'sourceOrders' => $sourceOrders,
            'scaleId' => $scaleId,
        ]);
    }

    /**
     * Transpaleo: Return compatible destination ShipmentOrders for a given source ShipmentOrder.
     */
    public function transpaleoCandidates(Request $request)
    {
        $sourceId = $request->input('source_id');
        if (!$sourceId) {
            return response()->json(['candidates' => []]);
        }

        $source = \App\Models\ShipmentOrder::with(['client', 'items.product'])
            ->findOrFail($sourceId);

        $sourceSpecs = $this->extractEnvasadoSpecs($source);

        $candidatesRaw = \App\Models\ShipmentOrder::with([
            'client',
            'items.product',
            'loadingOrders.weight_ticket',
            'weight_ticket',
        ])
            ->where('id', '!=', $source->id)
            ->whereRaw("UPPER(COALESCE(presentation, '')) LIKE '%ENVAS%'")
            ->whereNull('transpaleo_from_order_id')
            ->whereNull('transpaleo_to_order_id')
            ->whereNotIn('status', ['cancelled', 'completed', 'closed'])
            ->orderByDesc('created_at')
            ->limit(300)
            ->get();

        $candidates = [];
        foreach ($candidatesRaw as $cand) {
            if ($this->orderHasCompletedTicket($cand)) {
                continue;
            }

            $history = \App\Models\ShipmentProcessHistory::where('shipment_order_id', $cand->id)
                ->latest()
                ->first();
            $existingSamples = $this->resolveOrderSamples($cand, $history);
            if (count($existingSamples) > 0 || $cand->sampling_status === 'completed' || ($history && $history->sampling_status === 'completed')) {
                continue;
            }
            if (!$this->orderHasStowagePlan($cand, $history)) {
                continue;
            }

            $candSpecs = $this->extractEnvasadoSpecs($cand);
            if (!$this->areEnvasadoSpecsCompatible($sourceSpecs, $candSpecs)) {
                continue;
            }

            $hasPendingTicket = $this->orderHasInProgressTicket($cand);

            $candidates[] = [
                'id' => $cand->id,
                'folio' => $cand->folio,
                'client_name' => $cand->client?->name ?? $cand->client_name ?? 'N/A',
                'operator_name' => $cand->operator_name ?? 'N/A',
                'plates' => trim(($cand->tractor_plate ?? '') . ' / ' . ($cand->trailer_plate ?? ''), ' /'),
                'product' => $candSpecs['raw_product'],
                'base_product' => $candSpecs['base_product'],
                'bag_size' => $candSpecs['bag_size'] ?: 'N/A',
                'bag_type' => $candSpecs['bag_type'] ?: 'SIN TIPO',
                'sacks_count' => $candSpecs['display_sacks_count'],
                'programmed_tons' => $candSpecs['programmed_tons'],
                'has_pending_ticket' => $hasPendingTicket,
                'scale_state_label' => $hasPendingTicket ? 'Tarada (en planta)' : 'Pendiente de Tara',
                'created_at' => $cand->created_at?->format('d/m/Y H:i'),
            ];
        }

        return response()->json([
            'candidates' => $candidates,
        ]);
    }

    /**
     * Transpaleo: Execute sample transfer from source ShipmentOrder to destination ShipmentOrder.
     */
    public function storeTranspaleo(Request $request)
    {
        $validated = $request->validate([
            'source_order_id' => 'required|string',
            'destination_order_id' => 'required|string|different:source_order_id',
        ]);

        try {
            $result = DB::transaction(function () use ($validated) {
                $source = \App\Models\ShipmentOrder::with(['items.product', 'loadingOrders.weight_ticket', 'weight_ticket'])
                    ->where('id', $validated['source_order_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $destination = \App\Models\ShipmentOrder::with(['items.product', 'loadingOrders.weight_ticket', 'weight_ticket'])
                    ->where('id', $validated['destination_order_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($source->status === 'cancelled') {
                    throw new \Exception('La orden de embarque origen está cancelada.');
                }
                if (!empty($source->transpaleo_to_order_id)) {
                    throw new \Exception('Las muestras de la orden origen ya fueron transferidas anteriormente.');
                }
                if (!empty($destination->transpaleo_from_order_id) || !empty($destination->transpaleo_to_order_id)) {
                    throw new \Exception('La orden destino ya participó en un transpaleo.');
                }
                if (in_array($destination->status, ['cancelled', 'completed', 'closed'], true) || $this->orderHasCompletedTicket($destination)) {
                    throw new \Exception('La orden destino ya está cerrada, cancelada o destarada.');
                }

                $sourceHistory = \App\Models\ShipmentProcessHistory::where('shipment_order_id', $source->id)
                    ->latest()
                    ->first();
                $sourceSamples = $this->resolveOrderSamples($source, $sourceHistory);
                $sourceCompleted = (
                    ($source->sampling_status === 'completed' && !empty($source->sampling_completed_at)) ||
                    ($sourceHistory && $sourceHistory->sampling_status === 'completed' && !empty($sourceHistory->sampling_completed_at))
                ) && count($sourceSamples) > 0;

                if (!$sourceCompleted) {
                    throw new \Exception('La orden origen no tiene el muestreo completado.');
                }
                if (!$this->isSourceSamplingApproved($source, $sourceHistory)) {
                    throw new \Exception('Las muestras de la orden origen aún no han sido aprobadas/liberadas.');
                }

                $destHistory = \App\Models\ShipmentProcessHistory::where('shipment_order_id', $destination->id)
                    ->latest()
                    ->first();
                $destSamples = $this->resolveOrderSamples($destination, $destHistory);
                if (count($destSamples) > 0 || $destination->sampling_status === 'completed' || ($destHistory && $destHistory->sampling_status === 'completed')) {
                    throw new \Exception('La orden destino ya tiene muestras capturadas.');
                }
                if (!$this->orderHasStowagePlan($destination, $destHistory)) {
                    throw new \Exception('La orden destino aún no tiene su Nota de Estiba creada y aprobada (VoBo).');
                }

                $sourceSpecs = $this->extractEnvasadoSpecs($source);
                $destSpecs = $this->extractEnvasadoSpecs($destination);
                if (!$sourceSpecs['is_envasado'] || !$destSpecs['is_envasado']) {
                    throw new \Exception('El transpaleo aplica únicamente para órdenes de presentación ENVASADO.');
                }
                if (!$this->areEnvasadoSpecsCompatible($sourceSpecs, $destSpecs)) {
                    throw new \Exception('Las órdenes no coinciden en producto, cantidad de sacos o tipo/tamaño de saco.');
                }

                $completedAt = $sourceHistory?->sampling_completed_at ?? $source->sampling_completed_at ?? now();
                $samplingAvg = $sourceHistory?->sampling_avg ?? $source->sampling_avg;
                $now = now();

                // Copy samples to destination ShipmentOrder
                $destination->update([
                    'samples' => $sourceSamples,
                    'sampling_status' => 'completed',
                    'sampling_completed_at' => $completedAt,
                    'sampling_avg' => $samplingAvg,
                    'transpaleo_from_order_id' => $source->id,
                    'transpaleo_at' => $now,
                    'transpaleo_by' => auth()->id(),
                ]);

                // Sync destination ShipmentProcessHistory if it already exists
                if ($destHistory) {
                    $destHistory->update([
                        'samples' => $sourceSamples,
                        'sampling_status' => 'completed',
                        'sampling_completed_at' => $completedAt,
                        'sampling_avg' => $samplingAvg,
                    ]);
                }

                // Mark source as transferred and cancel active ticket if not yet destared
                $cancelledTicketsCount = 0;
                $hasCompletedTicket = $this->orderHasCompletedTicket($source);

                $sourceUpdates = [
                    'transpaleo_to_order_id' => $destination->id,
                    'transpaleo_at' => $now,
                    'transpaleo_by' => auth()->id(),
                ];

                if (!$hasCompletedTicket) {
                    $loadingOrderIds = \App\Models\LoadingOrder::where('shipment_order_id', $source->id)->pluck('id');

                    $cancelledTicketsCount = WeightTicket::where(function ($q) use ($source, $loadingOrderIds) {
                        $q->where('shipment_order_id', $source->id);
                        if ($loadingOrderIds->isNotEmpty()) {
                            $q->orWhereIn('loading_order_id', $loadingOrderIds);
                        }
                    })
                        ->where('weighing_status', 'in_progress')
                        ->update(['weighing_status' => 'cancelled']);

                    \App\Models\LoadingOrder::where('shipment_order_id', $source->id)
                        ->where('status', '!=', 'completed')
                        ->update(['status' => 'cancelled']);

                    $sourceUpdates['status'] = 'cancelled';
                }

                $source->update($sourceUpdates);

                return [
                    'source_folio' => $source->folio,
                    'destination_folio' => $destination->folio,
                    'cancelled_tickets' => $cancelledTicketsCount,
                ];
            });

            $msg = "Transpaleo realizado: muestras transferidas de OE {$result['source_folio']} a OE {$result['destination_folio']}.";
            if ($result['cancelled_tickets'] > 0) {
                $msg .= " El ticket pendiente de la OE origen fue cancelado.";
            }

            return redirect()->route('scale.transpaleo', ['scale_id' => $request->input('scale_id', 1)])
                ->with('success', $msg);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    private function resolveOrderSamples(\App\Models\ShipmentOrder $order, ?\App\Models\ShipmentProcessHistory $history = null): array
    {
        $samples = $order->samples ?? [];
        if (is_string($samples)) {
            $samples = json_decode($samples, true) ?: [];
        }
        $historySamples = $history?->samples ?? [];
        if (is_string($historySamples)) {
            $historySamples = json_decode($historySamples, true) ?: [];
        }
        if (is_array($historySamples) && count($historySamples) > (is_array($samples) ? count($samples) : 0)) {
            $samples = $historySamples;
        }
        return is_array($samples) ? $samples : [];
    }

    private function orderHasInProgressTicket(\App\Models\ShipmentOrder $order): bool
    {
        $loadingIds = $order->loadingOrders?->pluck('id') ?? collect();
        return WeightTicket::where(function ($q) use ($order, $loadingIds) {
            $q->where('shipment_order_id', $order->id);
            if ($loadingIds->isNotEmpty()) {
                $q->orWhereIn('loading_order_id', $loadingIds);
            }
        })->where('weighing_status', 'in_progress')->exists();
    }

    private function orderHasCompletedTicket(\App\Models\ShipmentOrder $order): bool
    {
        $loadingIds = $order->loadingOrders?->pluck('id') ?? collect();
        return WeightTicket::where(function ($q) use ($order, $loadingIds) {
            $q->where('shipment_order_id', $order->id);
            if ($loadingIds->isNotEmpty()) {
                $q->orWhereIn('loading_order_id', $loadingIds);
            }
        })->where('weighing_status', 'completed')->exists();
    }

    private function extractEnvasadoSpecs(\App\Models\ShipmentOrder $order): array
    {
        $presentation = mb_strtoupper(trim((string) ($order->presentation ?? '')), 'UTF-8');
        $isEnvasado = str_contains($presentation, 'ENVAS');

        $rawProduct = trim((string) ($order->product ?: ($order->items?->first()?->product?->name ?? '')));
        $baseProduct = mb_strtoupper(trim((string) preg_replace('/\s*-\s*\d+\s*KG\s*$/i', '', $rawProduct)), 'UTF-8');

        // Bag size: dedicated column -> product suffix -> sacks_count ("25 KG")
        $bagSize = trim((string) ($order->bag_size ?? ''));
        if ($bagSize === '' && preg_match('/(\d+)\s*KG\b/i', $rawProduct, $m)) {
            $bagSize = $m[1] . ' KG';
        }
        if ($bagSize === '' && preg_match('/^(\d+)\s*KG$/i', trim((string) ($order->sacks_count ?? '')), $m)) {
            $bagSize = $m[1] . ' KG';
        }
        $bagSize = mb_strtoupper(preg_replace('/\s+/', ' ', $bagSize), 'UTF-8');

        // Bag type: dedicated column -> observations ("TIPO DE SACO: ...") -> ClientOperatorAssignment / ExitOperator
        $bagType = trim((string) ($order->bag_type ?? ''));
        if ($bagType === '' && !empty($order->observations) && preg_match('/TIPO\s+DE\s+SACO:\s*([^,\r\n;\.]+)/i', $order->observations, $m)) {
            $bagType = trim($m[1]);
        }
        if ($bagType === '' && !empty($order->operator_name)) {
            $exitOp = \App\Models\ExitOperator::where('name', $order->operator_name)->first();
            $assignment = $exitOp && !empty($order->sales_order_id)
                ? \App\Models\ClientOperatorAssignment::where('operator_id', $exitOp->id)
                    ->where('sales_order_id', $order->sales_order_id)
                    ->first()
                : null;
            $bagType = (string) ($assignment?->type ?: ($exitOp?->type ?: ($assignment?->sack ?: ($exitOp?->sack ?: ''))));
        }
        $bagType = mb_strtoupper(preg_replace('/\s+/', ' ', trim($bagType)), 'UTF-8');

        $rawSacks = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($order->sacks_count ?? ''))), 'UTF-8');
        $programmedTons = (float) ($order->programmed_tons ?: 0);
        if ($programmedTons <= 0 && (float) ($order->programmed_weight ?? 0) > 0) {
            $w = (float) $order->programmed_weight;
            $programmedTons = $w > 200 ? ($w / 1000.0) : $w;
        }

        // Normalize sacks count: if manual numeric/SACOS is set, use it; otherwise derive from tons & bagSize
        $sacksNumeric = null;
        if ($rawSacks !== '' && !preg_match('/^\d+\s*KG$/i', $rawSacks) && preg_match('/(\d+)/', $rawSacks, $m)) {
            $sacksNumeric = (int) $m[1];
        } elseif ($programmedTons > 0 && preg_match('/(\d+)\s*KG/i', $bagSize, $m) && (int) $m[1] > 0) {
            $sacksNumeric = (int) round(($programmedTons * 1000) / (int) $m[1]);
        }

        $displaySacks = $sacksNumeric !== null
            ? "{$sacksNumeric} sacos"
            : ($rawSacks !== '' ? $rawSacks : "{$programmedTons} TM");

        return [
            'is_envasado' => $isEnvasado,
            'raw_product' => $rawProduct,
            'base_product' => $baseProduct,
            'bag_size' => $bagSize,
            'bag_type' => $bagType,
            'raw_sacks' => $rawSacks,
            'sacks_numeric' => $sacksNumeric,
            'programmed_tons' => round($programmedTons, 3),
            'display_sacks_count' => $displaySacks,
        ];
    }

    private function areEnvasadoSpecsCompatible(array $a, array $b): bool
    {
        if ($a['base_product'] === '' || $a['base_product'] !== $b['base_product']) {
            return false;
        }
        if ($a['bag_size'] !== $b['bag_size']) {
            return false;
        }
        if ($a['bag_type'] !== $b['bag_type']) {
            return false;
        }
        if ($a['sacks_numeric'] !== null && $b['sacks_numeric'] !== null) {
            if ($a['sacks_numeric'] !== $b['sacks_numeric']) {
                return false;
            }
        } elseif ($a['raw_sacks'] !== $b['raw_sacks']) {
            return false;
        }
        if (abs($a['programmed_tons'] - $b['programmed_tons']) >= 0.001) {
            return false;
        }
        return true;
    }

    private function isSourceSamplingApproved(\App\Models\ShipmentOrder $order, ?\App\Models\ShipmentProcessHistory $history): bool
    {
        $rawPlan = $order->stowage_plan ?? $history?->stowage_plan;
        $plan = is_string($rawPlan) ? (json_decode($rawPlan, true) ?: []) : (is_array($rawPlan) ? $rawPlan : []);

        $isBlocked = (bool) ($history?->is_sampling_blocked ?? ($plan['is_sampling_blocked'] ?? false));
        if ($isBlocked) {
            return false;
        }

        $releaseStatus = $history?->sampling_release_status ?? ($plan['sampling_release_status'] ?? null);
        return !empty($history?->finished_at)
            || !empty($order->loading_finished_at)
            || $releaseStatus === 'released';
    }

    private function orderHasStowagePlan(\App\Models\ShipmentOrder $order, ?\App\Models\ShipmentProcessHistory $history): bool
    {
        $rawPlan = $order->stowage_plan ?? $history?->stowage_plan;
        $plan = is_string($rawPlan) ? (json_decode($rawPlan, true) ?: []) : (is_array($rawPlan) ? $rawPlan : []);

        $hasPlan = (!empty($order->stowage_plan_saved_at) || !empty($history?->stowage_plan_saved_at))
            || count($plan) > 0;

        $voboStatus = $history?->vobo_status ?? ($plan['vobo_status'] ?? null);
        $voboBy = $history?->vobo_by ?? ($plan['vobo_by'] ?? null);

        return $hasPlan && $voboStatus === 'approved' && !empty($voboBy);
    }

    private function isOrderReadyAfterLoadOrTranspaleo(\App\Models\ShipmentOrder $shipmentOrder): bool
    {
        if (!empty($shipmentOrder->loading_finished_at) || $shipmentOrder->status === 'loaded') {
            return true;
        }

        if (!empty($shipmentOrder->transpaleo_from_order_id)) {
            $rawPlan = $shipmentOrder->stowage_plan;
            $planArr = is_string($rawPlan) ? (json_decode($rawPlan, true) ?: []) : (is_array($rawPlan) ? $rawPlan : []);
            if (($planArr['weight_adjustment_status'] ?? null) === 'pending') {
                return false;
            }
            if ($shipmentOrder->stowage_plan_status === 'completed' || !empty($planArr) || (int) ($shipmentOrder->stowage_count ?? 0) > 0) {
                return true;
            }
            $history = \App\Models\ShipmentProcessHistory::where('shipment_order_id', $shipmentOrder->id)->latest()->first();
            if ($history && ($history->stowage_plan_status === 'completed' || !empty($history->stowage_plan) || (int) ($history->stowage_count ?? 0) > 0)) {
                return true;
            }
        }

        return false;
    }
}
