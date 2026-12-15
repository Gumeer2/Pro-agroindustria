<?php

namespace App\Http\Controllers;

use App\Models\ExitOperator;
use App\Models\Client;
use App\Models\SalesOrder;
use App\Models\ClientOperatorAssignment;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExitOperatorController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        if ($user && $user->hasRole('Clientes') && !$user->hasRole('Admin')) {
            return redirect()->route('clients.index');
        }

        $query = ExitOperator::query();

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $cleanSearch = preg_replace('/[^a-zA-Z0-9]/', '', $search);
            $matchedClientIds = Client::where('business_name', 'like', "%{$search}%")
                ->orWhere('rfc', 'like', "%{$search}%")
                ->pluck('id');

            $query->where(function ($q) use ($search, $cleanSearch, $matchedClientIds) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('id', 'like', "%{$search}%")
                    ->orWhere('license', 'like', "%{$search}%")
                    ->orWhere('transport_line', 'like', "%{$search}%")
                    ->orWhere('real_transport_line', 'like', "%{$search}%")
                    ->orWhere('tractor_plate', 'like', "%{$search}%")
                    ->orWhere('trailer_plate', 'like', "%{$search}%")
                    ->orWhere('economic_number', 'like', "%{$search}%")
                    ->orWhere('brand_model', 'like', "%{$search}%")
                    ->orWhere('unit_type', 'like', "%{$search}%")
                    ->orWhereHas('clients', function ($sub) use ($search) {
                        $sub->where('business_name', 'like', "%{$search}%")
                            ->orWhere('rfc', 'like', "%{$search}%");
                    });

                if ($matchedClientIds->isNotEmpty()) {
                    $cIds = $matchedClientIds->toArray();
                    $q->orWhereHas('clients', function ($sub) use ($cIds) {
                        $sub->whereIn('clients.id', $cIds);
                    });
                    foreach ($cIds as $cid) {
                        $q->orWhereJsonContains('client_ids', (int)$cid)
                          ->orWhereJsonContains('client_ids', (string)$cid);
                    }
                }

                if (!empty($cleanSearch) && strlen($cleanSearch) >= 3) {
                    $q->orWhereRaw("REPLACE(REPLACE(tractor_plate, '-', ''), ' ', '') LIKE ?", ["%{$cleanSearch}%"])
                      ->orWhereRaw("REPLACE(REPLACE(trailer_plate, '-', ''), ' ', '') LIKE ?", ["%{$cleanSearch}%"]);
                }
            });
        }

        if ($request->filled('client_id') && $request->input('client_id') !== 'all') {
            $clientId = (int)$request->input('client_id');
            $query->where(function ($q) use ($clientId) {
                $q->whereHas('clients', function ($sub) use ($clientId) {
                    $sub->where('clients.id', $clientId);
                })
                ->orWhereJsonContains('client_ids', $clientId)
                ->orWhereJsonContains('client_ids', (string)$clientId);
            });
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        $operators = $query->with('clients')->orderBy('created_at', 'desc')->paginate(10);
        $clientsList = Client::orderBy('business_name')->get(['id', 'business_name']);
        $isDocumentadorOnly = $user && $user->hasRole('Documentador') && !$user->hasRole('Admin');

        return Inertia::render('Documentation/ExitOperators/Index', [
            'operators' => $operators,
            'clients' => $clientsList,
            'filters' => $request->only(['search', 'status', 'client_id']),
            'can_edit_operators' => !$isDocumentadorOnly,
            'can_delete_operators' => !$isDocumentadorOnly,
        ]);
    }

    private function ensurePartNumberColumn(): void
    {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('client_operator_assignments') &&
                !\Illuminate\Support\Facades\Schema::hasColumn('client_operator_assignments', 'part_number')) {
                \Illuminate\Support\Facades\Schema::table('client_operator_assignments', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->unsignedTinyInteger('part_number')->nullable()->after('type');
                });
            }
        } catch (\Throwable $e) {
            // Ignore schema errors safely
        }
    }

    /**
     * Determina si una asignación de operador aún se encuentra en proceso activo
     * (pendiente de documentar, cargando, pendiente de destare en báscula, o dentro de planta sin salida en vigilancia).
     */
    private function isAssignmentInActiveProcess(ClientOperatorAssignment $assignment): bool
    {
        $destareStatus = strtolower(trim((string) ($assignment->destare_status ?? '')));
        if (empty($destareStatus) || $destareStatus === 'pending') {
            return true;
        }

        // Si cuenta con Orden de Embarque vinculada, verificar que esté completamente cerrada (salida en vigilancia)
        if (!empty($assignment->shipment_order_id)) {
            $oe = \App\Models\ShipmentOrder::find($assignment->shipment_order_id);
            if ($oe && !in_array($oe->status, ['cancelled', 'closed'], true)) {
                return true;
            }
        }

        // Verificar también si la Orden de Carga vinculada sigue activa
        if (!empty($assignment->loading_order_id)) {
            $lo = \App\Models\LoadingOrder::find($assignment->loading_order_id);
            if ($lo && !in_array($lo->status, ['cancelled', 'closed', 'completed'], true) && ($lo->destare_status ?? '') !== 'completed') {
                return true;
            }
        }

        // Verificar si el operador aún sigue dentro de planta en Vigilancia (sin salida registrada) para ese cliente
        $inPlantLog = \App\Models\AccessLog::where('subject_id', $assignment->operator_id)
            ->where(function ($q) {
                $q->where('subject_type', \App\Models\ExitOperator::class)
                  ->orWhere('subject_type', 'App\Models\ExitOperator')
                  ->orWhere('subject_type', 'like', '%ExitOperator%');
            })
            ->whereIn('status', ['pending', 'in_plant'])
            ->whereNull('exit_at')
            ->with('shipmentOrders')
            ->latest('id')
            ->first();

        if ($inPlantLog) {
            $asgClientId = $assignment->salesOrder?->client_id;
            if (!empty($assignment->shipment_order_id) && $inPlantLog->shipmentOrders->contains('id', $assignment->shipment_order_id)) {
                return true;
            }
            if ($asgClientId && $inPlantLog->shipmentOrders->where('status', '!=', 'cancelled')->contains('client_id', $asgClientId)) {
                return true;
            }
            if ($inPlantLog->shipmentOrders->isEmpty()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Obtiene la información del cliente con el que un operador tiene actualmente una asignación con proceso inconcluso.
     */
    private function getActiveProcessForOperator(int $operatorId, ?int $excludeAssignmentId = null): ?array
    {
        $assignments = ClientOperatorAssignment::with(['salesOrder.client'])
            ->where('operator_id', $operatorId)
            ->when($excludeAssignmentId, fn ($q) => $q->where('id', '!=', $excludeAssignmentId))
            ->orderBy('id', 'desc')
            ->get();

        foreach ($assignments as $asg) {
            if (!$asg->salesOrder || !$asg->salesOrder->client_id) {
                continue;
            }
            if ($this->isAssignmentInActiveProcess($asg)) {
                return [
                    'assignment_id' => $asg->id,
                    'client_id' => (int) $asg->salesOrder->client_id,
                    'client_name' => $asg->salesOrder->client?->business_name ?? 'OTRO CLIENTE',
                    'sales_order_folio' => $asg->salesOrder->folio ?? 'OV',
                ];
            }
        }

        // También verificar si existe una Orden de Embarque activa (no cancelada ni cerrada con salida) para este operador
        $op = ExitOperator::find($operatorId);
        if ($op && !empty($op->name)) {
            $activeOe = \App\Models\ShipmentOrder::with(['client', 'sales_order'])
                ->where('operator_name', $op->name)
                ->whereNotIn('status', ['cancelled', 'closed'])
                ->latest('created_at')
                ->first();
            if ($activeOe && ($activeOe->client_id || $activeOe->sales_order?->client_id)) {
                $oeClientId = (int) ($activeOe->client_id ?: $activeOe->sales_order->client_id);
                return [
                    'assignment_id' => null,
                    'client_id' => $oeClientId,
                    'client_name' => $activeOe->client?->business_name ?? $activeOe->client_name ?? 'OTRO CLIENTE',
                    'sales_order_folio' => $activeOe->sales_order?->folio ?? $activeOe->folio,
                ];
            }
        }

        return null;
    }

    public function create(Request $request)
    {
        $this->ensurePartNumberColumn();
        $user = $request->user();
        $isClientUser = $user && $user->hasRole('Clientes') && !$user->hasRole('Admin');
        $from = $request->query('from');

        if ($isClientUser && $from !== 'clients') {
            return redirect()->route('documentation.exit-operators.create', ['from' => 'clients']);
        }

        $clientMatch = null;
        if ($isClientUser) {
            $clientMatch = Client::where('business_name', $user->name)
                ->orWhere('rfc', $user->username)
                ->orWhere('contact_info', 'like', "%{$user->email}%")
                ->first();
        }

        $clients = $clientMatch ? collect([$clientMatch]) : Client::orderBy('business_name')->get(['id', 'business_name', 'rfc', 'bag_types']);

        // Detectar para todos los operadores si ya tienen una asignación con proceso activo/inconcluso
        $operators = ExitOperator::with('clients')->orderBy('name')->get()->map(function ($op) {
            $op->client_ids = $op->clients->pluck('id')->values()->toArray();
            $activeProc = $this->getActiveProcessForOperator((int) $op->id);
            $op->active_client_id = $activeProc['client_id'] ?? null;
            $op->active_client_name = $activeProc['client_name'] ?? null;
            $op->active_sales_order_folio = $activeProc['sales_order_folio'] ?? null;
            $op->active_assignment_id = $activeProc['assignment_id'] ?? null;
            return $op;
        });

        $salesOrdersQuery = SalesOrder::with(['client', 'product'])
            ->whereIn('status', ['created', 'open']);
        if ($clientMatch) {
            $salesOrdersQuery->where('client_id', $clientMatch->id);
        }
        $salesOrders = $salesOrdersQuery->orderBy('created_at', 'desc')->get();

        // Acumulado programado a operadores por OV (solo asignaciones pendientes por destarar)
        // Lo que ya se destaró se descuenta directamente en el 'balance' de la SalesOrder mediante loaded_quantity
        $pendingProgrammed = ClientOperatorAssignment::where(function ($q) {
                $q->whereNull('destare_status')
                  ->orWhere('destare_status', 'pending');
            })
            ->selectRaw('sales_order_id, SUM(tm) as total_tm')
            ->groupBy('sales_order_id')
            ->pluck('total_tm', 'sales_order_id');

        $salesOrders->each(function ($so) use ($pendingProgrammed) {
            $prog = (float) ($pendingProgrammed[$so->id] ?? 0);
            $so->setAttribute('programmed_quantity', $prog);
            $so->setAttribute('available_balance', max(0, (float) $so->balance - $prog));
        });

        // Asignaciones de operadores a Órdenes de Venta (un registro por asignación)
        $assignmentsQuery = ClientOperatorAssignment::with([
            'operator.clients',
            'salesOrder.product',
            'salesOrder.client'
        ]);
        if ($clientMatch) {
            $assignmentsQuery->whereHas('salesOrder', function ($q) use ($clientMatch) {
                $q->where('client_id', $clientMatch->id);
            });
        }
        $clientAssignments = $assignmentsQuery->orderBy('updated_at', 'desc')->get();

        $now = now()->timezone('America/Mexico_City');
        $currentOperationalDate = $now->hour < 5 ? $now->subDay()->toDateString() : $now->toDateString();

        // Backfill part_number on existing FULL assignments that don't have one yet so deleting 1ra Parte never shifts 2da Parte
        $fullGroups = $clientAssignments->filter(function ($a) {
            return $a->operator && str_contains(strtoupper($a->operator->unit_type ?? ''), 'FULL');
        })->groupBy('operator_id');

        foreach ($fullGroups as $opId => $group) {
            $sortedAsc = $group->sortBy('id')->values();
            $usedParts = $sortedAsc->pluck('part_number')->filter()->map(fn ($v) => (int) $v)->toArray();
            foreach ($sortedAsc as $idx => $asg) {
                if (empty($asg->part_number)) {
                    $assignedPart = !in_array(1, $usedParts, true) ? 1 : (!in_array(2, $usedParts, true) ? 2 : ($idx + 1));
                    $usedParts[] = $assignedPart;
                    $asg->part_number = $assignedPart;
                    ClientOperatorAssignment::where('id', $asg->id)->update(['part_number' => $assignedPart]);
                }
            }
        }

        $clientAssignments->each(function ($assignment) use ($pendingProgrammed) {
            $updated = $assignment->updated_at ? $assignment->updated_at->copy()->timezone('America/Mexico_City') : null;
            if ($updated) {
                // Corte a las 5:00 AM: si la hora es < 5, pertenece a la jornada del día anterior
                $opDate = $updated->hour < 5 ? $updated->copy()->subDay()->toDateString() : $updated->toDateString();
                $assignment->setAttribute('operational_date', $opDate);
                $assignment->setAttribute('formatted_updated_at', $updated->format('d/m/Y H:i'));
            } else {
                $assignment->setAttribute('operational_date', null);
                $assignment->setAttribute('formatted_updated_at', null);
            }

            // Exponer atributos del operador directamente en la asignación para total compatibilidad
            if ($assignment->operator) {
                $assignment->setAttribute('name', $assignment->operator->name);
                $assignment->setAttribute('transport_line', $assignment->operator->transport_line);
                $assignment->setAttribute('real_transport_line', $assignment->operator->real_transport_line);
                $assignment->setAttribute('tractor_plate', $assignment->operator->tractor_plate);
                $assignment->setAttribute('trailer_plate', $assignment->operator->trailer_plate);
                $assignment->setAttribute('economic_number', $assignment->operator->economic_number);
                $assignment->setAttribute('unit_type', $assignment->operator->unit_type);
                $assignment->setAttribute('clients', $assignment->operator->clients);
            }

            $assignment->setAttribute('destare_status', $assignment->destare_status ?? 'pending');
            $assignment->setAttribute('destared_tm', $assignment->destared_tm ? (float) $assignment->destared_tm : null);
            $assignment->setAttribute('part_number', $assignment->part_number ? (int) $assignment->part_number : null);

            $hasActiveOrder = false;
            $activeOrderFolio = null;
            if (!empty($assignment->shipment_order_id)) {
                $oe = \App\Models\ShipmentOrder::find($assignment->shipment_order_id);
                if ($oe && $oe->status !== 'cancelled') {
                    $hasActiveOrder = true;
                    $activeOrderFolio = $oe->folio;
                }
            }
            $assignment->setAttribute('has_active_shipment_order', $hasActiveOrder);
            $assignment->setAttribute('active_shipment_order_folio', $activeOrderFolio);

            if ($assignment->salesOrder) {
                $prog = (float) ($pendingProgrammed[$assignment->sales_order_id] ?? 0);
                $assignment->setAttribute('programmed_quantity', $prog);
                $assignment->setAttribute('available_balance', (float) $assignment->salesOrder->balance);
                $assignment->setAttribute('updated_balance', max(0, (float) $assignment->salesOrder->balance - $prog));
            }
        });


        return Inertia::render('Documentation/ExitOperators/Create', [
            'clients' => $clients,
            'operators' => $operators,
            'sales_orders' => $salesOrders,
            'client_operators' => $clientAssignments,
            'exit_operator_types' => \App\Models\ExitOperatorType::orderBy('name')->get(),
            'current_operational_date' => $currentOperationalDate,
            'from' => $from,
            'module' => ($isClientUser || $from === 'clients') ? 'clients' : 'documentation',
            'context_module' => ($isClientUser || $from === 'clients') ? 'clients' : 'documentation',
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $isClientUser = $user && $user->hasRole('Clientes') && !$user->hasRole('Admin');
        $from = $request->input('from');

        if ($isClientUser && $from !== 'clients') {
            abort(403, 'No tiene autorización para realizar esta acción.');
        }

        if ($from === 'clients') {
            $this->ensurePartNumberColumn();
            $validated = $request->validate([
                'assignment_id' => 'nullable|integer|exists:client_operator_assignments,id',
                'operator_id' => 'required|integer|exists:exit_operators,id',
                'sales_order_id' => 'required|uuid|exists:sales_orders,id',
                'presentation' => 'required|string|max:100',
                'tm' => 'required|numeric|min:0.01',
                'sack' => 'nullable|string|max:100',
                'type' => 'nullable|string|max:100',
                'part_number' => 'nullable|integer|min:1|max:2',
            ], [
                'sales_order_id.required' => 'Debe seleccionar una Orden de Venta (OV).',
                'operator_id.required' => 'Debe seleccionar un operador.',
                'tm.required' => 'Debe ingresar el tonelaje a programar.',
                'tm.min' => 'El tonelaje debe ser mayor a 0.',
            ]);

            $operator = ExitOperator::with('clients')->findOrFail($validated['operator_id']);

            if ($operator->status === 'vetoed') {
                return back()->withErrors(['operator_id' => 'Este operador se encuentra vetado y no puede ser seleccionado.']);
            }

            $hasClients = $operator->clients->isNotEmpty() || (!empty($operator->client_ids) && count($operator->client_ids) > 0);
            if (!$hasClients) {
                return back()->withErrors(['operator_id' => 'El operador seleccionado no tiene ningún cliente asignado y no puede ser procesado.']);
            }

            $salesOrder = SalesOrder::with('client')->findOrFail($validated['sales_order_id']);

            // Validar que el operador NO tenga una asignación activa con otro cliente cuyo proceso aún no haya terminado en general
            $activeProcess = $this->getActiveProcessForOperator(
                (int) $operator->id,
                !empty($validated['assignment_id']) ? (int) $validated['assignment_id'] : null
            );

            if ($activeProcess && (int) $activeProcess['client_id'] !== (int) $salesOrder->client_id) {
                return back()->withErrors([
                    'operator_id' => "El operador {$operator->name} ya cuenta con una asignación activa que aún no ha terminado todo el proceso en general. No se le puede asignar a otro cliente hasta que concluya todo su proceso."
                ]);
            }

            if ($isClientUser) {
                $clientMatch = Client::where('business_name', $user->name)
                    ->orWhere('rfc', $user->username)
                    ->orWhere('contact_info', 'like', "%{$user->email}%")
                    ->first();
                if ($clientMatch) {
                    if ($salesOrder->client_id !== $clientMatch->id) {
                        return back()->withErrors(['sales_order_id' => 'No tiene autorización para asignar esta Orden de Venta.']);
                    }
                    $isAssignedToClient = $operator->clients->contains('id', $clientMatch->id) ||
                        (is_array($operator->client_ids) && in_array($clientMatch->id, $operator->client_ids));
                    if (!$isAssignedToClient) {
                        return back()->withErrors(['operator_id' => 'El operador seleccionado no está asignado a su empresa (' . $clientMatch->business_name . '). Solo se pueden validar operadores asignados a su cliente.']);
                    }
                }
            } else {
                // Para roles administrativos (Admin, Documentador), si el operador no estaba vinculado a este cliente, se asocia automáticamente sin bloquear
                if (!$operator->clients->contains('id', $salesOrder->client_id)) {
                    $operator->clients()->syncWithoutDetaching([$salesOrder->client_id]);
                }
            }
            // Saldo disponible en este módulo: saldo de la OV menos lo pendiente por programar de otros operadores
            $alreadyProgrammedOther = ClientOperatorAssignment::where('sales_order_id', $salesOrder->id)
                ->where(function ($q) {
                    $q->whereNull('destare_status')
                      ->orWhere('destare_status', 'pending');
                })
                ->when(!empty($validated['assignment_id']), function ($q) use ($validated) {
                    $q->where('id', '!=', $validated['assignment_id']);
                })
                ->sum('tm');

            $effectiveBalance = max(0, (float) $salesOrder->balance - (float) $alreadyProgrammedOther);

            if ((float) $validated['tm'] > $effectiveBalance) {
                return back()->withErrors([
                    'tm' => "El tonelaje programado ({$validated['tm']} TM) excede el saldo disponible restante de la OV ({$effectiveBalance} TM). Solo puede programar lo que queda disponible."
                ]);
            }

            $isGranel = mb_strtoupper(trim($validated['presentation']), 'UTF-8') === 'GRANEL';
            $sackVal = (!$isGranel && !empty($validated['sack'])) ? mb_strtoupper(trim($validated['sack']), 'UTF-8') : null;
            $typeVal = (!$isGranel && !empty($validated['type'])) ? trim($validated['type']) : null;

            $currentAssignment = !empty($validated['assignment_id'])
                ? ClientOperatorAssignment::find($validated['assignment_id'])
                : null;

            $isOpFull = str_contains(strtoupper($operator->unit_type ?? ''), 'FULL');
            $partNumberVal = null;
            if ($isOpFull) {
                if (!empty($validated['part_number'])) {
                    $partNumberVal = (int) $validated['part_number'];
                } elseif ($currentAssignment && !empty($currentAssignment->part_number)) {
                    $partNumberVal = (int) $currentAssignment->part_number;
                } else {
                    $existingParts = ClientOperatorAssignment::where('operator_id', $operator->id)
                        ->where(function ($q) {
                            $q->whereNull('destare_status')
                              ->orWhere('destare_status', 'pending');
                        })
                        ->pluck('part_number')
                        ->filter()
                        ->map(fn ($v) => (int) $v)
                        ->toArray();
                    $partNumberVal = !in_array(1, $existingParts, true) ? 1 : 2;
                }
            }

            if ($currentAssignment) {
                $currentAssignment->update([
                    'operator_id' => $operator->id,
                    'sales_order_id' => $salesOrder->id,
                    'presentation' => mb_strtoupper(trim($validated['presentation']), 'UTF-8'),
                    'tm' => $validated['tm'],
                    'original_tm' => $currentAssignment->destare_status === 'completed' ? $currentAssignment->original_tm : $validated['tm'],
                    'sack' => $sackVal,
                    'type' => $typeVal,
                    'part_number' => $partNumberVal,
                ]);

                // Sincronizar cambios (TM, Saco, Tipo, Presentación) con la Orden de Embarque si ya está creada
                $this->syncLinkedShipmentOrderFromAssignment($currentAssignment, $salesOrder, (float) $validated['tm'], $validated['presentation'], $sackVal, $typeVal);
            } else {
                ClientOperatorAssignment::create([
                    'operator_id' => $operator->id,
                    'sales_order_id' => $salesOrder->id,
                    'presentation' => mb_strtoupper(trim($validated['presentation']), 'UTF-8'),
                    'tm' => $validated['tm'],
                    'original_tm' => $validated['tm'],
                    'destare_status' => 'pending',
                    'sack' => $sackVal,
                    'type' => $typeVal,
                    'part_number' => $partNumberVal,
                ]);
            }


            // También actualizamos el operador con su asignación más reciente
            $operator->update([
                'sales_order_id' => $salesOrder->id,
                'presentation' => mb_strtoupper(trim($validated['presentation']), 'UTF-8'),
                'tm' => $validated['tm'],
                'sack' => $sackVal,
                'type' => $typeVal,
            ]);

            foreach ($operator->clients as $client) {
                $operator->clients()->updateExistingPivot($client->id, [
                    'sales_order_id' => $salesOrder->id,
                    'presentation' => mb_strtoupper(trim($validated['presentation']), 'UTF-8'),
                    'tm' => $validated['tm'],
                    'sack' => $sackVal,
                    'type' => $typeVal,
                ]);
            }

            return redirect()->route('documentation.exit-operators.create', ['from' => 'clients'])
                ->with('success', '¡Operador ' . $operator->name . ' asignado correctamente a la OV ' . $salesOrder->folio . '!');
        }

        $isFullUnit = str_contains(strtoupper($request->input('unit_type', '')), 'FULL');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'license' => 'required|string|max:255',
            'transport_line' => 'required|string|max:255',
            'economic_number' => 'required|string|max:255',
            'real_transport_line' => 'required|string|max:255',
            'policy' => 'required|string|max:255',
            'unit_type' => 'required|string|max:255',
            'validity' => 'required|date',
            'brand_model' => 'required|string|max:255',
            'tractor_plate' => 'required|string|max:255',
            'trailer_plate' => ($isFullUnit || str_contains(strtoupper($request->input('unit_type', '')), 'TRACTO')) ? 'required|string|max:255' : 'nullable|string|max:255',
            'trailer_plate_2' => $isFullUnit ? 'required|string|max:255' : 'nullable|string|max:255',
            'clients' => 'nullable|array',
            'clients.*' => 'integer|exists:clients,id',
            'client_ids' => 'nullable|array',
            'client_ids.*' => 'integer|exists:clients,id',
        ]);

        if ($isFullUnit && !empty($validated['trailer_plate_2'])) {
            $validated['trailer_plate'] = trim($validated['trailer_plate'] ?? '') . ' / ' . trim($validated['trailer_plate_2']);
        }
        unset($validated['trailer_plate_2']);

        $clientIds = $request->input('clients', $request->input('client_ids', []));
        $validated['client_ids'] = !empty($clientIds) ? array_values(array_unique(array_map('intval', (array)$clientIds))) : null;
        unset($validated['clients']);

        // Normalize to uppercase (Multibyte safe)
        foreach (['name', 'license', 'transport_line', 'economic_number', 'real_transport_line', 'policy', 'unit_type', 'brand_model', 'tractor_plate', 'trailer_plate'] as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = mb_strtoupper(trim($validated[$field]), 'UTF-8');
            }
        }

        // Solo el Administrador puede modificar Línea real, Póliza, Vigencia y Licencia
        if (!$user || !$user->hasRole('Admin')) {
            $validated['real_transport_line'] = $operator->real_transport_line;
            $validated['policy'] = $operator->policy;
            $validated['validity'] = $operator->validity;
            $validated['license'] = $operator->license;
        }

        $this->ensureTransportLinesExist($validated['transport_line']);

        $operator = ExitOperator::create($validated);
        if (!empty($validated['client_ids'])) {
            $operator->clients()->sync($validated['client_ids']);
        }

        return redirect()->route('documentation.exit-operators.index')->with('success', '¡Operador registrado con éxito!');
    }

    public function edit($id)
    {
        $user = request()->user();
        if ($user && $user->hasRole('Clientes') && !$user->hasRole('Admin')) {
            return redirect()->route('clients.index');
        }
        if ($user && $user->hasRole('Documentador') && !$user->hasRole('Admin')) {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'Los usuarios con rol Documentador no tienen permiso para modificar operadores.');
        }

        $operator = ExitOperator::with('clients')->findOrFail($id);

        if ($operator->status === 'vetoed') {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'No se puede editar un operador que ha sido vetado.');
        }

        // If client_ids is empty on record but pivot has rows, ensure client_ids is populated
        if (empty($operator->client_ids) && $operator->clients->isNotEmpty()) {
            $operator->client_ids = $operator->clients->pluck('id')->toArray();
        }

        $clients = Client::orderBy('business_name')->get(['id', 'business_name', 'rfc']);

        return Inertia::render('Documentation/ExitOperators/Edit', [
            'operator' => $operator,
            'clients' => $clients,
            'is_admin' => (bool) ($user && $user->hasRole('Admin')),
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        if ($user && $user->hasRole('Clientes') && !$user->hasRole('Admin')) {
            return redirect()->route('clients.index');
        }
        if ($user && $user->hasRole('Documentador') && !$user->hasRole('Admin')) {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'Los usuarios con rol Documentador no tienen permiso para modificar operadores.');
        }

        $user = $request->user();
        if ($user && $user->hasRole('Documentador') && !$user->hasRole('Admin')) {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'Los usuarios con rol Documentador no tienen permiso para eliminar operadores.');
        }

        $operator = ExitOperator::findOrFail($id);

        if ($operator->status === 'vetoed') {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'No se puede actualizar la información de un operador vetado.');
        }

        $isFullUnit = str_contains(strtoupper($request->input('unit_type', '')), 'FULL');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'license' => 'required|string|max:255',
            'transport_line' => 'required|string|max:255',
            'economic_number' => 'required|string|max:255',
            'real_transport_line' => 'required|string|max:255',
            'policy' => 'required|string|max:255',
            'unit_type' => 'required|string|max:255',
            'validity' => 'required|date',
            'brand_model' => 'required|string|max:255',
            'tractor_plate' => 'required|string|max:255',
            'trailer_plate' => ($isFullUnit || str_contains(strtoupper($request->input('unit_type', '')), 'TRACTO')) ? 'required|string|max:255' : 'nullable|string|max:255',
            'trailer_plate_2' => $isFullUnit ? 'required|string|max:255' : 'nullable|string|max:255',
            'clients' => 'nullable|array',
            'clients.*' => 'integer|exists:clients,id',
            'client_ids' => 'nullable|array',
            'client_ids.*' => 'integer|exists:clients,id',
        ]);

        if ($isFullUnit && !empty($validated['trailer_plate_2'])) {
            $validated['trailer_plate'] = trim($validated['trailer_plate'] ?? '') . ' / ' . trim($validated['trailer_plate_2']);
        }
        unset($validated['trailer_plate_2']);

        $clientIds = $request->input('clients', $request->input('client_ids', []));
        $validated['client_ids'] = !empty($clientIds) ? array_values(array_unique(array_map('intval', (array)$clientIds))) : null;
        unset($validated['clients']);

        // Normalize to uppercase (Multibyte safe)
        foreach (['name', 'license', 'transport_line', 'economic_number', 'real_transport_line', 'policy', 'unit_type', 'brand_model', 'tractor_plate', 'trailer_plate'] as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = mb_strtoupper(trim($validated[$field]), 'UTF-8');
            }
        }

        // Solo el Administrador puede modificar Línea real, Póliza, Vigencia y Licencia
        if (!$user || !$user->hasRole('Admin')) {
            $validated['real_transport_line'] = $operator->real_transport_line;
            $validated['policy'] = $operator->policy;
            $validated['validity'] = $operator->validity;
            $validated['license'] = $operator->license;
        }

        $this->ensureTransportLinesExist($validated['transport_line']);

        $oldName = $operator->name;
        $operator->update($validated);
        $operator->clients()->sync($validated['client_ids'] ?? []);

        // Sync with pending shipment orders
        \App\Models\ShipmentOrder::where('operator_name', $oldName)
            ->whereIn('status', ['created', 'authorized', 'weighing_in', 'loading'])
            ->update([
            'operator_name' => $operator->name,
            'transport_company' => $operator->transport_line,
            'unit_type' => $operator->unit_type,
            'tractor_plate' => $operator->tractor_plate,
            'trailer_plate' => $operator->trailer_plate,
            'economic_number' => $operator->economic_number,
            'unit_number' => $operator->brand_model,
            'license_number' => $operator->license,
        ]);

        return redirect()->route('documentation.exit-operators.index')->with('success', '¡Información actualizada con éxito!');
    }

    public function toggleStatus($id)
    {
        $user = request()->user();
        if ($user && $user->hasRole('Clientes') && !$user->hasRole('Admin')) {
            return redirect()->route('clients.index');
        }

        $user = $request->user();
        if ($user && $user->hasRole('Documentador') && !$user->hasRole('Admin')) {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'Los usuarios con rol Documentador no tienen permiso para eliminar operadores.');
        }

        $operator = ExitOperator::findOrFail($id);
        $operator->status = $operator->status === 'active' ? 'vetoed' : 'active';
        $operator->save();

        $message = $operator->status === 'vetoed' ? 'Operador vetado correctamente.' : 'Operador activado correctamente.';
        return back()->with('success', $message);
    }

    public function qr($id)
    {
        $user = request()->user();
        if ($user && $user->hasRole('Clientes') && !$user->hasRole('Admin')) {
            return redirect()->route('clients.index');
        }

        $user = $request->user();
        if ($user && $user->hasRole('Documentador') && !$user->hasRole('Admin')) {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'Los usuarios con rol Documentador no tienen permiso para eliminar operadores.');
        }

        $operator = ExitOperator::findOrFail($id);

        if ($operator->status === 'vetoed') {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'No se puede generar QR para un operador vetado.');
        }

        $logoPath = public_path('logo_pro_agro.png');
        if (!file_exists($logoPath)) {
            $logoPath = public_path('images/logo_proagro.png');
        }
        $logoBase64 = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;

        return Inertia::render('Documentation/ExitOperators/Qr', [
            'operator' => $operator,
            'logo' => $logoBase64,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $from = $request->query('from', $request->input('from'));

        if ($from === 'clients') {
            $assignment = ClientOperatorAssignment::with(['operator', 'salesOrder'])->findOrFail($id);
            $user = $request->user();
            $isClientUser = $user && $user->hasRole('Clientes') && !$user->hasRole('Admin');

            if ($isClientUser) {
                $clientMatch = Client::where('business_name', $user->name)
                    ->orWhere('rfc', $user->username)
                    ->orWhere('contact_info', 'like', "%{$user->email}%")
                    ->first();

                if ($clientMatch && $assignment->salesOrder && $assignment->salesOrder->client_id !== $clientMatch->id) {
                    return back()->withErrors(['error' => 'No tiene autorización para eliminar esta asignación.']);
                }
            }

            $opName = $assignment->operator?->name ?? 'Operador';
            $ovFolio = $assignment->salesOrder?->folio ?? '';
            $assignment->delete();

            return redirect()->route('documentation.exit-operators.create', ['from' => 'clients'])
                ->with('success', "Asignación del operador {$opName}" . ($ovFolio ? " (OV: {$ovFolio})" : "") . " eliminada correctamente.");
        }

        $user = $request->user();
        if ($user && $user->hasRole('Documentador') && !$user->hasRole('Admin')) {
            return redirect()->route('documentation.exit-operators.index')
                ->with('error', 'Los usuarios con rol Documentador no tienen permiso para eliminar operadores.');
        }

        $operator = ExitOperator::findOrFail($id);
        $operator->delete();

        return redirect()->route('documentation.exit-operators.index')->with('success', 'Operador eliminado correctamente.');
    }

    /**
     * Helper to ensure transport lines exist in the catalogue.
     */
    private function ensureTransportLinesExist(...$names)
    {
        foreach ($names as $name) {
            if (empty($name)) continue;
            
            $normalized = mb_strtoupper(trim($name), 'UTF-8');
            
            \App\Models\TransportLine::firstOrCreate(['name' => $normalized]);
        }
    }

    /**
     * Sync changes (TM, Saco, Tipo, Presentación, OV) from an updated ClientOperatorAssignment
     * to its already-created ShipmentOrder without touching unrelated records.
     */
    private function syncLinkedShipmentOrderFromAssignment(
        ClientOperatorAssignment $assignment,
        SalesOrder $salesOrder,
        float $tm,
        string $presentation,
        ?string $sackVal,
        ?string $typeVal
    ): void {
        $shipmentOrder = null;
        if (!empty($assignment->shipment_order_id)) {
            $shipmentOrder = \App\Models\ShipmentOrder::find($assignment->shipment_order_id);
        }
        if (!$shipmentOrder && !empty($assignment->loading_order_id)) {
            $loadingOrder = \App\Models\LoadingOrder::find($assignment->loading_order_id);
            if ($loadingOrder && !empty($loadingOrder->shipment_order_id)) {
                $shipmentOrder = \App\Models\ShipmentOrder::find($loadingOrder->shipment_order_id);
            }
        }

        if (!$shipmentOrder || in_array($shipmentOrder->status, ['completed', 'closed', 'cancelled'], true)) {
            return;
        }

        $oldSalesOrderId = $shipmentOrder->sales_order_id;
        $presUpper = mb_strtoupper(trim($presentation), 'UTF-8');
        $isGranel = ($presUpper === 'GRANEL');

        $baseProduct = trim((string) preg_replace('/\s*-\s*\d+\s*KG\s*$/i', '', (string) ($shipmentOrder->product ?? '')));
        if ($baseProduct === '' && !empty($salesOrder->product)) {
            $baseProduct = trim((string) $salesOrder->product);
        }

        $cleanObs = trim((string) preg_replace('/\bTIPO DE SACO:\s*[^,\r\n;\.]+/i', '', (string) ($shipmentOrder->observations ?? '')));
        $cleanObs = trim((string) preg_replace('/\s{2,}/', ' ', $cleanObs));

        $updates = [
            'sales_order_id' => $salesOrder->id,
            'client_id' => $salesOrder->client_id,
            'presentation' => $presUpper,
            'programmed_tons' => $tm,
        ];

        if ($isGranel) {
            $updates['product'] = $baseProduct !== '' ? $baseProduct : $shipmentOrder->product;
            $updates['bag_size'] = null;
            $updates['bag_type'] = null;
            $updates['sacks_count'] = null;
            $updates['observations'] = $cleanObs !== '' ? $cleanObs : null;
        } else {
            $sackNumeric = $sackVal ? preg_replace('/[^0-9]/', '', $sackVal) : '';
            $bagSize = $sackNumeric !== ''
                ? ($sackNumeric . ' KG')
                : ($sackVal ? mb_strtoupper(trim($sackVal), 'UTF-8') : null);

            $updates['product'] = ($bagSize && $baseProduct !== '')
                ? ($baseProduct . ' - ' . $bagSize)
                : ($baseProduct !== '' ? $baseProduct : $shipmentOrder->product);
            $updates['bag_size'] = $bagSize;
            $updates['bag_type'] = $typeVal ? mb_strtoupper(trim($typeVal), 'UTF-8') : null;

            if ($sackNumeric !== '' && (int) $sackNumeric > 0 && $tm > 0) {
                $calcSacks = (int) round(($tm * 1000) / (int) $sackNumeric);
                $updates['sacks_count'] = "{$calcSacks} SACOS";
            } elseif ($bagSize) {
                $updates['sacks_count'] = $bagSize;
            }

            if ($typeVal) {
                $typeText = 'TIPO DE SACO: ' . mb_strtoupper(trim($typeVal), 'UTF-8');
                $updates['observations'] = $cleanObs !== '' ? ($cleanObs . ' ' . $typeText) : $typeText;
            } else {
                $updates['observations'] = $cleanObs !== '' ? $cleanObs : null;
            }
        }

        $shipmentOrder->update($updates);

        $salesOrder->syncLoadedQuantity();
        if ($oldSalesOrderId && $oldSalesOrderId !== $salesOrder->id) {
            $oldSalesOrder = SalesOrder::find($oldSalesOrderId);
            $oldSalesOrder?->syncLoadedQuantity();
        }
    }
}
