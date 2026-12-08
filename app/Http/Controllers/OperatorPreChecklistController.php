<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ExitOperator;
use App\Models\OperatorPreChecklist;
use App\Models\ShipmentOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class OperatorPreChecklistController extends Controller
{
    /**
     * Display the standalone operator pre-entry checklist page.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (
            $user &&
            $user->hasRole('Vigilancia Caseta') &&
            !$user->hasRole('Vigilancia Supervisor') &&
            !$user->hasRole('Admin') &&
            !$user->hasRole('admin')
        ) {
            return redirect()->route('surveillance.index');
        }

        $checklists = OperatorPreChecklist::orderBy('created_at', 'desc')
            ->get()
            ->map(function ($item) {
                // 1. Check if operator was already officially registered in Documentación (ExitOperator)
                $existingOfficial = $this->findSimilarExitOperatorWithPlate(
                    $item->operator_name,
                    $item->tractor_plate
                );

                if ($existingOfficial) {
                    if ($existingOfficial['status'] === 'vetoed') {
                        $docCheck = [
                            'documented' => false,
                            'match_type' => 'official',
                            'similarity' => $existingOfficial['similarity'],
                            'order' => null,
                            'warning' => "ALERTA DE VETO: El operador {$existingOfficial['name']} está VETADO (" . ($existingOfficial['veto_reason'] ?: 'Sin motivo') . "). No se dio de alta.",
                        ];
                    } else {
                        DB::transaction(function () use ($item) {
                            $this->deleteChecklistWithPhotos($item);
                        });
                        return null;
                    }
                } else {
                    $docCheck = $this->findMatchingShipmentOrder($item);

                    // 2. Automatic promotion when documented in ShipmentOrder
                    if ($docCheck['documented']) {
                        $similar = $this->findSimilarExitOperator($item->operator_name);

                        if ($similar && $similar['status'] === 'vetoed') {
                            $docCheck['warning'] = "ALERTA DE VETO: El operador similar {$similar['name']} está VETADO (" . ($similar['veto_reason'] ?: 'Sin motivo') . "). No se dio de alta.";
                        } else {
                            DB::transaction(function () use ($item, $similar) {
                                if (!$similar) {
                                    $trailerPlate = $item->is_full && $item->trailer_plate_2
                                        ? "{$item->trailer_plate_1} / {$item->trailer_plate_2}"
                                        : $item->trailer_plate_1;

                                    ExitOperator::create([
                                        'name' => $item->operator_name,
                                        'transport_line' => $item->transport_line,
                                        'economic_number' => $item->economic_number,
                                        'tractor_plate' => $item->tractor_plate,
                                        'trailer_plate' => $trailerPlate,
                                        'client_ids' => $item->client_id ? [$item->client_id] : null,
                                        'status' => 'active',
                                    ]);
                                }

                                $this->deleteChecklistWithPhotos($item);
                            });

                            return null;
                        }
                    }
                }

                return [
                    'id' => $item->id,
                    'operator_name' => $item->operator_name,
                    'economic_number' => $item->economic_number,
                    'transport_line' => $item->transport_line,
                    'client_id' => $item->client_id,
                    'client_name' => $item->client_name,
                    'tractor_plate' => $item->tractor_plate,
                    'tractor_plate_photo_url' => $item->tractor_plate_photo
                        ? Storage::url($item->tractor_plate_photo)
                        : null,
                    'trailer_plate_1' => $item->trailer_plate_1,
                    'trailer_plate_1_photo_url' => $item->trailer_plate_1_photo
                        ? Storage::url($item->trailer_plate_1_photo)
                        : null,
                    'is_full' => (bool) $item->is_full,
                    'trailer_plate_2' => $item->trailer_plate_2,
                    'trailer_plate_2_photo_url' => $item->trailer_plate_2_photo
                        ? Storage::url($item->trailer_plate_2_photo)
                        : null,
                    'inspection_date' => $item->inspection_date?->format('Y-m-d'),
                    'inspection_time' => $item->inspection_time,
                    'created_at' => $item->created_at?->toIso8601String(),
                    'documentation_check' => $docCheck,
                ];
            })
            ->filter()
            ->values();

        $clients = Client::orderBy('business_name')
            ->get(['id', 'business_name']);

        return Inertia::render('Surveillance/OperatorChecklist', [
            'checklists' => $checklists,
            'clients' => $clients,
        ]);
    }

    /**
     * Store a new first-time operator pre-checklist entry.
     * Does NOT query ExitOperator for the operator name (free-text first-time entry).
     */
    public function store(Request $request)
    {
        $user = $request->user();
        if (
            $user &&
            $user->hasRole('Vigilancia Caseta') &&
            !$user->hasRole('Vigilancia Supervisor') &&
            !$user->hasRole('Admin') &&
            !$user->hasRole('admin')
        ) {
            abort(403, 'El rol Vigilancia Caseta no tiene permiso para crear nuevos registros en el Checklist Pre-Entrada.');
        }

        $validated = $request->validate([
            'operator_name' => 'required|string|max:255',
            'economic_number' => 'nullable|string|max:100',
            'transport_line' => 'required|string|max:255',
            'client_id' => 'nullable|exists:clients,id',
            'client_name' => 'nullable|string|max:255',
            'tractor_plate' => 'required|string|max:50',
            'tractor_plate_photo' => 'nullable|image|max:5120',
            'trailer_plate_1' => 'required|string|max:50',
            'trailer_plate_1_photo' => 'nullable|image|max:5120',
            'is_full' => 'boolean',
            'trailer_plate_2' => 'required_if:is_full,true,1|nullable|string|max:50',
            'trailer_plate_2_photo' => 'nullable|image|max:5120',
            'inspection_date' => 'required|date',
            'inspection_time' => 'required|string|max:10',
        ]);

        $existingOfficial = $this->findSimilarExitOperatorWithPlate(
            $validated['operator_name'],
            $validated['tractor_plate']
        );

        if ($existingOfficial) {
            if ($existingOfficial['status'] === 'vetoed') {
                return back()->withErrors([
                    'operator_vetoed' => "ALERTA DE VETO: El operador {$existingOfficial['name']} (Tracto: {$existingOfficial['tractor_plate']}) ya está registrado y se encuentra VETADO.",
                ]);
            }

            return back()->withErrors([
                'operator_exists' => "El operador {$existingOfficial['name']} (Tracto: {$existingOfficial['tractor_plate']}) ya se encuentra registrado en la lista oficial.",
            ]);
        }

        $tractorPhotoPath = $request->hasFile('tractor_plate_photo')
            ? $request->file('tractor_plate_photo')->store('pre-checklists', 'public')
            : null;

        $trailer1PhotoPath = $request->hasFile('trailer_plate_1_photo')
            ? $request->file('trailer_plate_1_photo')->store('pre-checklists', 'public')
            : null;

        $isFull = filter_var($validated['is_full'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $trailer2PhotoPath = ($isFull && $request->hasFile('trailer_plate_2_photo'))
            ? $request->file('trailer_plate_2_photo')->store('pre-checklists', 'public')
            : null;

        OperatorPreChecklist::create([
            'operator_name' => mb_strtoupper(trim($validated['operator_name'])),
            'economic_number' => isset($validated['economic_number']) && trim($validated['economic_number']) !== ''
                ? mb_strtoupper(trim($validated['economic_number']))
                : null,
            'transport_line' => mb_strtoupper(trim($validated['transport_line'])),
            'client_id' => $validated['client_id'] ?? null,
            'client_name' => !empty($validated['client_name'])
                ? mb_strtoupper(trim($validated['client_name']))
                : '',
            'tractor_plate' => mb_strtoupper(trim($validated['tractor_plate'])),
            'tractor_plate_photo' => $tractorPhotoPath,
            'trailer_plate_1' => mb_strtoupper(trim($validated['trailer_plate_1'])),
            'trailer_plate_1_photo' => $trailer1PhotoPath,
            'is_full' => $isFull,
            'trailer_plate_2' => $isFull && !empty($validated['trailer_plate_2'])
                ? mb_strtoupper(trim($validated['trailer_plate_2']))
                : null,
            'trailer_plate_2_photo' => $trailer2PhotoPath,
            'inspection_date' => $validated['inspection_date'],
            'inspection_time' => $validated['inspection_time'],
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'Operador registrado en el checklist previo.');
    }

    /**
     * Verify documentation/QR status (automatic lookup or direct QR scan)
     * and check for similar existing official operators in ExitOperator.
     */
    public function verifyDocumentation(Request $request, $id)
    {
        $checklist = OperatorPreChecklist::findOrFail($id);
        $qrCode = trim((string) $request->input('qr_code', ''));

        $docResult = $qrCode !== ''
            ? $this->findShipmentOrderByQr($checklist, $qrCode)
            : $this->findMatchingShipmentOrder($checklist);

        $similarOperator = $this->findSimilarExitOperator($checklist->operator_name);

        return response()->json([
            'documentation_check' => $docResult,
            'similar_official_operator' => $similarOperator,
        ]);
    }

    /**
     * Promote the checklist operator to the official ExitOperator list
     * and remove them from the temporary pre-checklist.
     */
    public function promoteToOfficial(Request $request, $id)
    {
        $checklist = OperatorPreChecklist::findOrFail($id);

        $qrCode = trim((string) $request->input('qr_code', ''));
        $docCheck = $qrCode !== ''
            ? $this->findShipmentOrderByQr($checklist, $qrCode)
            : $this->findMatchingShipmentOrder($checklist);

        if (!$docCheck['documented']) {
            return response()->json([
                'message' => 'El operador aún está pendiente de documentación / QR. No se puede dar de alta todavía.',
            ], 422);
        }

        $linkOperatorId = $request->input('link_operator_id');
        $forceNew = filter_var($request->input('force_new', false), FILTER_VALIDATE_BOOLEAN);

        if (!$linkOperatorId && !$forceNew) {
            $similar = $this->findSimilarExitOperator($checklist->operator_name);
            if ($similar) {
                return response()->json([
                    'requires_confirmation' => true,
                    'similar_operator' => $similar,
                    'message' => "Se encontró un operador similar ya registrado: {$similar['name']}.",
                ], 409);
            }
        }

        if ($linkOperatorId) {
            $existing = ExitOperator::findOrFail($linkOperatorId);
            if ($existing->status === 'vetoed') {
                return response()->json([
                    'message' => "ALERTA DE SEGURIDAD: El operador {$existing->name} se encuentra VETADO. Motivo: " . ($existing->veto_reason ?: 'No especificado'),
                ], 422);
            }

            DB::transaction(function () use ($checklist) {
                $this->deleteChecklistWithPhotos($checklist);
            });

            return response()->json([
                'message' => "Operador vinculado con el registro oficial existente ({$existing->name}) y eliminado del checklist.",
            ]);
        }

        DB::transaction(function () use ($checklist) {
            $trailerPlate = $checklist->is_full && $checklist->trailer_plate_2
                ? "{$checklist->trailer_plate_1} / {$checklist->trailer_plate_2}"
                : $checklist->trailer_plate_1;

            ExitOperator::create([
                'name' => $checklist->operator_name,
                'transport_line' => $checklist->transport_line,
                'economic_number' => $checklist->economic_number,
                'tractor_plate' => $checklist->tractor_plate,
                'trailer_plate' => $trailerPlate,
                'client_ids' => $checklist->client_id ? [$checklist->client_id] : null,
                'status' => 'active',
            ]);

            $this->deleteChecklistWithPhotos($checklist);
        });

        return response()->json([
            'message' => "Operador {$checklist->operator_name} dado de alta oficialmente y eliminado del checklist.",
        ]);
    }

    /**
     * Delete a checklist entry manually.
     */
    public function destroy($id)
    {
        $checklist = OperatorPreChecklist::findOrFail($id);
        $this->deleteChecklistWithPhotos($checklist);

        return back()->with('success', 'Registro eliminado del checklist.');
    }

    /**
     * Automatic match: ShipmentOrder active, without prior entry, created on/after inspection date,
     * requiring >= 80% operator name similarity AND matching tractor plate.
     */
    private function findMatchingShipmentOrder(OperatorPreChecklist $checklist): array
    {
        $inspectionStart = $checklist->inspection_date
            ? $checklist->inspection_date->copy()->startOfDay()
            : now()->startOfDay();

        $activeOrders = ShipmentOrder::with('client')
            ->whereNotIn('status', ['cancelled', 'closed', 'completed'])
            ->where('created_at', '>=', $inspectionStart)
            ->whereDoesntHave('accessLogs', function ($q) {
                $q->whereIn('status', ['in_plant', 'completed']);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $normChecklistName = $this->normalizeText($checklist->operator_name);
        $normChecklistPlate = $this->normalizePlate($checklist->tractor_plate);

        $otherOperatorSamePlate = null;

        foreach ($activeOrders as $order) {
            $normOrderPlate = $this->normalizePlate((string) $order->tractor_plate);
            if ($normOrderPlate === '') {
                continue;
            }
            similar_text($normChecklistPlate, $normOrderPlate, $platePercent);
            if ($platePercent < 80) {
                continue;
            }

            $normOrderName = $this->normalizeText((string) $order->operator_name);
            similar_text($normChecklistName, $normOrderName, $percent);

            if ($percent >= 80) {
                return [
                    'documented' => true,
                    'match_type' => 'auto',
                    'similarity' => round($percent, 1),
                    'order' => [
                        'id' => $order->id,
                        'folio' => $order->folio,
                        'operator_name' => $order->operator_name,
                        'tractor_plate' => $order->tractor_plate,
                        'client_name' => $order->client?->business_name ?? $order->client_name,
                        'status' => $order->status,
                    ],
                    'warning' => null,
                ];
            }

            if (!$otherOperatorSamePlate) {
                $otherOperatorSamePlate = "El tracto {$checklist->tractor_plate} tiene una orden activa ({$order->folio}) a nombre de {$order->operator_name}.";
            }
        }

        return [
            'documented' => false,
            'match_type' => null,
            'similarity' => null,
            'order' => null,
            'warning' => $otherOperatorSamePlate,
        ];
    }

    /**
     * Direct QR scan lookup against ShipmentOrder by folio or UUID.
     */
    private function findShipmentOrderByQr(OperatorPreChecklist $checklist, string $qrCode): array
    {
        $cleanQr = trim($qrCode);
        if (str_starts_with($cleanQr, 'OP ')) {
            $parts = explode('|', substr($cleanQr, 3));
            $cleanQr = trim($parts[0] ?? $cleanQr);
        }

        $order = ShipmentOrder::with('client')
            ->where('folio', $cleanQr)
            ->orWhere('id', $cleanQr)
            ->first();

        if (!$order) {
            return [
                'documented' => false,
                'match_type' => 'qr',
                'similarity' => null,
                'order' => null,
                'warning' => "No se encontró ninguna orden de embarque con el QR/folio: {$qrCode}.",
            ];
        }

        if (in_array($order->status, ['cancelled', 'closed', 'completed'])) {
            return [
                'documented' => false,
                'match_type' => 'qr',
                'similarity' => null,
                'order' => null,
                'warning' => "La orden {$order->folio} está {$order->status} y no es válida para ingreso.",
            ];
        }

        $normChecklistName = $this->normalizeText($checklist->operator_name);
        $normOrderName = $this->normalizeText((string) $order->operator_name);
        similar_text($normChecklistName, $normOrderName, $percent);

        return [
            'documented' => true,
            'match_type' => 'qr',
            'similarity' => round($percent, 1),
            'order' => [
                'id' => $order->id,
                'folio' => $order->folio,
                'operator_name' => $order->operator_name,
                'tractor_plate' => $order->tractor_plate,
                'client_name' => $order->client?->business_name ?? $order->client_name,
                'status' => $order->status,
            ],
            'warning' => $percent < 80
                ? "QR válido ({$order->folio}), aunque el nombre en la orden ({$order->operator_name}) difiere del checklist."
                : null,
        ];
    }

    /**
     * Check ExitOperator for an official operator matching both name (>= 80%) and tractor plate (>= 80%).
     */
    private function findSimilarExitOperatorWithPlate(string $operatorName, string $tractorPlate): ?array
    {
        $normTargetName = $this->normalizeText($operatorName);
        $normTargetPlate = $this->normalizePlate($tractorPlate);
        if ($normTargetName === '' || $normTargetPlate === '') {
            return null;
        }

        $bestMatch = null;
        $bestScore = 0;

        ExitOperator::select(['id', 'name', 'status', 'tractor_plate', 'transport_line', 'veto_reason'])
            ->chunk(200, function ($operators) use ($normTargetName, $normTargetPlate, &$bestMatch, &$bestScore) {
                foreach ($operators as $op) {
                    $normOpPlate = $this->normalizePlate((string) $op->tractor_plate);
                    if ($normOpPlate === '') {
                        continue;
                    }
                    similar_text($normTargetPlate, $normOpPlate, $platePercent);
                    if ($platePercent < 80) {
                        continue;
                    }

                    $normOpName = $this->normalizeText((string) $op->name);
                    similar_text($normTargetName, $normOpName, $namePercent);
                    if ($namePercent >= 80) {
                        $score = ($namePercent + $platePercent) / 2;
                        if ($score > $bestScore) {
                            $bestScore = $score;
                            $bestMatch = [
                                'id' => $op->id,
                                'name' => $op->name,
                                'status' => $op->status,
                                'tractor_plate' => $op->tractor_plate,
                                'transport_line' => $op->transport_line,
                                'veto_reason' => $op->veto_reason,
                                'similarity' => round($namePercent, 1),
                            ];
                        }
                    }
                }
            });

        return $bestMatch;
    }

    /**
     * Check ExitOperator for a similar existing operator (>= 80% name similarity).
     */
    private function findSimilarExitOperator(string $operatorName): ?array
    {
        $normTarget = $this->normalizeText($operatorName);
        if ($normTarget === '') {
            return null;
        }

        $bestMatch = null;
        $bestPercent = 0;

        ExitOperator::select(['id', 'name', 'status', 'tractor_plate', 'transport_line', 'veto_reason'])
            ->chunk(200, function ($operators) use ($normTarget, &$bestMatch, &$bestPercent) {
                foreach ($operators as $op) {
                    $normOp = $this->normalizeText((string) $op->name);
                    similar_text($normTarget, $normOp, $percent);
                    if ($percent >= 80 && $percent > $bestPercent) {
                        $bestPercent = $percent;
                        $bestMatch = [
                            'id' => $op->id,
                            'name' => $op->name,
                            'status' => $op->status,
                            'tractor_plate' => $op->tractor_plate,
                            'transport_line' => $op->transport_line,
                            'veto_reason' => $op->veto_reason,
                            'similarity' => round($percent, 1),
                        ];
                    }
                }
            });

        return $bestMatch;
    }

    private function deleteChecklistWithPhotos(OperatorPreChecklist $checklist): void
    {
        foreach (['tractor_plate_photo', 'trailer_plate_1_photo', 'trailer_plate_2_photo'] as $col) {
            if ($checklist->$col) {
                Storage::disk('public')->delete($checklist->$col);
            }
        }
        $checklist->delete();
    }

    private function normalizeText(string $text): string
    {
        $text = mb_strtoupper(trim($text), 'UTF-8');
        $replacements = [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
        ];
        $text = strtr($text, $replacements);
        return preg_replace('/\s+/', ' ', $text) ?? $text;
    }

    private function normalizePlate(string $plate): string
    {
        $plate = mb_strtoupper(trim($plate), 'UTF-8');
        return preg_replace('/[^A-Z0-9]/', '', $plate) ?? $plate;
    }
}
