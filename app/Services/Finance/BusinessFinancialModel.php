<?php

namespace App\Services\Finance;

class BusinessFinancialModel
{
    // UIT por defecto (2025); el servicio que usa el modelo pasa la vigente desde la configuración
    public const DEFAULT_UIT = 5500.0;
    // Valores que se usan si el usuario no los indica (se declaran como supuestos y se pueden cambiar)
    public const DEFAULT_COK = 0.15;
    public const DEFAULT_HORIZONTE = 5;
    public const DEFAULT_PLAZO_MESES = 12;
    public const DEFAULT_RMV = 1230.0;

    public function compute(array $input): array
    {
        $missing = $this->missing($input);
        if ($missing) {
            return ['completo' => false, 'faltantes' => $missing];
        }

        $p = $this->parameters($input['parametros'] ?? [], $input);
        // Valores de ley de este plan (UIT, sueldo mínimo, IGV, tasas del impuesto, topes): los usan las fórmulas
        FinancialFormulas::useLaw($p['ley']);
        $years = $p['horizonte_anios'];

        // Escenarios: las ventas y el costo variable por unidad cambian en un porcentaje (0 en el escenario probable)
        $salesFactor = 1 + (float) ($input['ajuste']['ventas'] ?? 0);
        $unitCostFactor = 1 + (float) ($input['ajuste']['costo_variable'] ?? 0);

        // ---------- IGV de las compras ----------
        // Si las ventas están afectas al IGV, el IGV de las compras (insumos, servicios, activos) es crédito fiscal:
        // los costos se registran sin él y se recupera al pagar el IGV de las ventas. Si no están afectas
        // (Amazonía, Nuevo RUS, producto exonerado), no se recupera y forma parte del costo
        $withIgv = $p['ventas_afectas_igv'];
        // Cada compra puede indicar su IGV: incluido en el monto, aparte (se paga además) o no lleva.
        // Sin indicación, se deduce del concepto (el alquiler, las licencias o los honorarios no llevan IGV)
        // y se guarda para declararlo como supuesto. $split da [costo, crédito fiscal]
        $igvAssumed = ['incluido' => [], 'no' => []];
        $split = function (float $amount, array $item) use ($withIgv, &$igvAssumed): array {
            $concept = (string) ($item['concepto'] ?? '');
            $flag = $item['igv'] ?? null;
            if (!in_array($flag, ['incluido', 'aparte', 'no'], true)) {
                $flag = FinancialFormulas::bearsIgv($concept) ? 'incluido' : 'no';
                if ($concept !== '' && $amount > 0) {
                    $igvAssumed[$flag][$concept] = true;
                }
            }
            $paid = $flag === 'aparte' ? $amount * (1 + FinancialFormulas::law('igv')) : $amount;
            $igv = $flag === 'no' ? 0.0 : $paid - $paid / (1 + FinancialFormulas::law('igv'));

            return $withIgv ? [$paid - $igv, $igv] : [$paid, 0.0];
        };

        // ---------- Productos: precio sin IGV, costo variable unitario y ventas del año 1 ----------
        // Comisiones sobre la venta (tarjeta, delivery, vendedores): tasa × parte de las ventas que la paga × precio cobrado
        $commissions = array_values(array_filter($input['comisiones'] ?? [], fn ($c) => (float) ($c['tasa'] ?? 0) > 0));
        // Promociones (descuentos, 2x1, "1 gratis cada N"): descuento × parte de las ventas que lo recibe. Bajan el
        // precio efectivo de todas las unidades vendidas
        $promotions = array_values(array_filter($input['promociones'] ?? [], fn ($x) => (float) ($x['descuento'] ?? 0) > 0));
        $discount = min(1.0, array_sum(array_map(fn ($x) => (float) $x['descuento'] * (float) ($x['participacion'] ?? 1), $promotions)));
        $products = array_map(function (array $product) use ($p, $salesFactor, $unitCostFactor, $split, $commissions, $discount) {
            $sales = array_map(fn ($units) => (float) $units * $salesFactor, array_pad(array_slice(array_values($product['ventas'] ?? []), 0, 12), 12, 0));
            $listPrice = FinancialFormulas::priceWithoutIgv((float) $product['precio'], $p['ventas_afectas_igv'] && $p['precio_incluye_igv']);
            $netPrice = $listPrice * (1 - $discount);
            $charged = $netPrice * ($p['ventas_afectas_igv'] ? 1 + FinancialFormulas::law('igv') : 1);
            $commission = [0.0, 0.0];
            foreach ($commissions as $c) {
                [$cost, $igv] = $split((float) $c['tasa'] * (float) ($c['participacion'] ?? 1) * $charged, $c);
                $commission = [$commission[0] + $cost, $commission[1] + $igv];
            }
            // Merma: si se pierde una parte de los insumos, por cada unidad vendida hay que comprar más. Solo con la
            // receta (insumos por unidad); un costo mensual ya es lo que se compra, con la merma incluida
            $waste = !empty($product['insumos']) || isset($product['cvu']) ? $p['merma'] : 0.0;
            $materials = $this->unitVariableCost($product, fn (float $v, array $item) => $split($v, $item)[0]) * $unitCostFactor / (1 - $waste);
            $materialsIgv = $this->unitVariableCost($product, fn (float $v, array $item) => $split($v, $item)[1]) * $unitCostFactor / (1 - $waste);

            return [
                'concepto' => (string) $product['concepto'],
                'unidad' => (string) ($product['unidad'] ?? 'unidad'),
                'precio' => (float) $product['precio'],
                // Si las ventas no están afectas al IGV (zona exonerada, Nuevo RUS, producto exonerado), el precio no lo incluye
                'precio_sin_igv' => $netPrice,
                // Precio de lista (sin IGV) antes de las promociones, y la merma aplicada a sus insumos
                'precio_lista_sin_igv' => $listPrice,
                'merma' => $waste,
                // Costo variable por unidad: insumos (suben con la inflación) + comisiones (siguen al precio)
                'cvu' => $materials + $commission[0],
                'cvu_insumos' => $materials,
                'comision' => $commission[0],
                // IGV de las compras de cada unidad (crédito fiscal); 0 si las ventas no están afectas
                'cvu_igv' => $materialsIgv + $commission[1],
                'cvu_insumos_igv' => $materialsIgv,
                'comision_igv' => $commission[1],
                'ventas' => $sales,
                // Parte de sus ventas que se cobra después: la del producto (crédito solo a un tipo de cliente) o la general
                'ventas_credito' => isset($product['ventas_credito']) ? max(0.0, min(1.0, (float) $product['ventas_credito'])) : $p['ventas_credito'],
                'unidades_anio1' => array_sum($sales),
                // Demanda del año 1 antes del tope de capacidad (los años siguientes crecen desde ella)
                'demanda_anio1' => array_sum($sales),
                // Si se vende por unidades enteras (vasos, platos), las ventas de los años siguientes también se redondean
                'entero' => !array_filter($sales, fn ($units) => abs($units - round($units)) > 1e-9),
            ];
        }, array_values($input['productos']));

        // ---------- Tope por capacidad: no se vende más de lo que el negocio puede atender o producir ----------
        // Servicios y perecibles: cada mes, lo que pasa de la capacidad no se atiende. Lo que se puede almacenar:
        // el tope es la capacidad del año (se produce antes en los meses bajos). Lo no atendido se reparte entre los
        // productos según su parte de las ventas. Sin dato de capacidad no hay tope
        $monthlyCapacity = (float) ($input['capacidad_mensual'] ?? 0);
        // Capacidad de cada año: la inicial o la de la última ampliación que ya rige (más personal, equipos u horas)
        $expansions = $monthlyCapacity > 0 ? array_filter($input['capacidad_ampliada'] ?? [], fn ($value, $year) => (int) $year > 1 && (float) $value > 0, ARRAY_FILTER_USE_BOTH) : [];
        ksort($expansions);
        $capacityOf = function (int $year) use ($monthlyCapacity, $expansions): float {
            $capacity = $monthlyCapacity;
            foreach ($expansions as $from => $value) {
                if ($year >= (int) $from) {
                    $capacity = (float) $value;
                }
            }

            return $capacity;
        };
        $demandByMonth = array_map(fn ($m) => array_sum(array_map(fn ($product) => $product['ventas'][$m], $products)), range(0, 11));
        $demandYear1 = array_sum($demandByMonth);
        // Parte de la demanda que se atiende si la demanda del año 1 se multiplica por $factor
        $servedShare = function (float $factor, float $capacity) use ($demandByMonth, $demandYear1, $p): float {
            $total = $demandYear1 * $factor;
            if ($capacity <= 0 || $total <= 0) {
                return 1.0;
            }
            $served = $p['ventas_almacenables']
                ? min($total, 12 * $capacity)
                : array_sum(array_map(fn ($units) => min($units * $factor, $capacity), $demandByMonth));

            return min(1.0, $served / $total);
        };
        if ($monthlyCapacity > 0) {
            $annualShare = $servedShare(1.0, $monthlyCapacity);
            foreach ($products as &$product) {
                foreach ($product['ventas'] as $m => $units) {
                    $share = $p['ventas_almacenables']
                        ? $annualShare
                        : ($demandByMonth[$m] > $monthlyCapacity ? $monthlyCapacity / $demandByMonth[$m] : 1.0);
                    $product['ventas'][$m] = $units * $share;
                }
                $product['unidades_anio1'] = array_sum($product['ventas']);
            }
            unset($product);
        }

        // ---------- Costos fijos mensuales (año 1), con la planilla ----------
        $otherFixed = 0.0;
        $fixedIgvMonthly = 0.0;
        // Estado de resultados por función: mano de obra directa (costo de ventas), gastos administrativos y de ventas
        $byFunction = ['produccion' => 0.0, 'administrativo' => 0.0, 'ventas' => 0.0];
        foreach ($input['costos_fijos'] ?? [] as $cost) {
            $gross = (float) $cost['valor'] / FinancialFormulas::monthsPerPayment($cost['frecuencia'] ?? 'mensual');
            [$net, $igv] = $split($gross, $cost);
            $otherFixed += $net;
            $fixedIgvMonthly += $igv;
            $byFunction[FinancialFormulas::costFunction((string) ($cost['concepto'] ?? ''), $cost['subgrupo'] ?? null)] += $net;
        }

        $payroll = [];
        $payrollAnnual = 0.0;
        $belowMinimum = [];
        // Puestos que se contratan en un año posterior (para ampliar la capacidad): su costo entra desde ese año
        $laterPayroll = [];
        foreach ($input['puestos'] ?? [] as $position) {
            $hours = isset($position['horas_dia']) && $position['horas_dia'] !== null ? (float) $position['horas_dia'] : null;
            $detail = FinancialFormulas::annualPayroll((float) $position['sueldo'], (float) ($position['cantidad'] ?? 1), $p['regimen_laboral'], $hours);
            $function = FinancialFormulas::staffFunction((string) $position['concepto']);
            $fromYear = max(1, (int) ($position['desde_anio'] ?? 1));
            if ($fromYear > 1) {
                $laterPayroll[] = [
                    'concepto' => (string) $position['concepto'],
                    'funcion' => $function,
                    'desde_anio' => $fromYear,
                    'sueldo_mensual' => (float) $position['sueldo'],
                    'cantidad' => (float) ($position['cantidad'] ?? 1),
                    ...$detail,
                ];
                continue;
            }
            $byFunction[$function] += $detail['total'] / 12;
            $payroll[] = [
                'concepto' => (string) $position['concepto'],
                'funcion' => $function,
                'sueldo_mensual' => (float) $position['sueldo'],
                'cantidad' => (float) ($position['cantidad'] ?? 1),
                'horas_dia' => $hours,
                'medio_tiempo' => $hours !== null && $hours > 0 && $hours < 4,
                // Cómo se paga: por mes, por día o por hora (tarifa × horas × días)
                'pago' => $position['pago'] ?? null,
                ...$detail,
            ];
            $payrollAnnual += $detail['total'];
            // En planilla, el sueldo no puede ser menor que la remuneración mínima (proporcional si trabaja menos de 8 horas)
            $minimum = $p['rmv'] * ($hours !== null && $hours > 0 ? min(1.0, $hours / 8) : 1.0);
            if ($p['regimen_laboral'] !== 'SIN_PLANILLA' && (float) $position['sueldo'] < $minimum - 0.005) {
                $belowMinimum[] = sprintf('%s (S/ %s al mes; el mínimo%s es S/ %s)', $position['concepto'], number_format((float) $position['sueldo'], 2, '.', ' '),
                    $hours !== null && $hours < 8 ? ' para ' . rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.') . ' horas al día' : '', number_format($minimum, 2, '.', ' '));
            }
        }

        $fixedMonthly = $otherFixed + $payrollAnnual / 12;

        // ---------- Inversión ----------
        $assets = array_map(function ($asset) use ($split) {
            [$net, $igv] = $split((float) $asset['valor'] * (float) ($asset['cantidad'] ?? 1), $asset);

            // Aporte en bienes: un activo que un socio ya tiene y entrega al negocio. Entra a la inversión por su valor,
            // pero no se compra (no sale caja ni hay IGV que recuperar); sus reposiciones sí se compran
            $inKind = !empty($asset['aporte']) && max(0, (int) ($asset['anio_compra'] ?? 1) - 1) === 0;

            return [
                'concepto' => (string) $asset['concepto'],
                // En bienes: su valor completo (no hay IGV que separar); la reposición, sin el IGV que se recupera
                'costo' => $inKind ? $net + $igv : $net,
                'costo_reposicion' => $net,
                'igv' => $inKind ? 0.0 : $igv,
                'igv_reposicion' => $igv,
                'aporte' => $inKind,
                'vida_util' => (float) $asset['vida_util'],
                // Año en que se compra: 0 = antes de empezar (inversión inicial); n = al cierre del año n (se usa
                // desde el año n + 1). Se indica como "en el año 3", es decir, al cierre del año 2
                'compra' => max(0, (int) ($asset['anio_compra'] ?? 1) - 1),
            ];
        }, $input['activos'] ?? []);
        $assets = array_values(array_filter($assets, fn ($asset) => $asset['compra'] < $years));
        $initialAssets = array_filter($assets, fn ($asset) => $asset['compra'] === 0);
        $assetsTotal = array_sum(array_column($initialAssets, 'costo'));
        $preoperative = 0.0;
        $preoperativeIgv = 0.0;
        foreach ($input['preoperativos'] ?? [] as $item) {
            [$net, $igv] = $split((float) $item['valor'], $item);
            $preoperative += $net;
            $preoperativeIgv += $igv;
        }
        // IGV de la inversión: se paga al comprar y se recupera con el IGV de las ventas (crédito fiscal)
        // Inventario inicial: lo que se compra antes de vender para tener stock. No es gasto (se repone con lo que se
        // vende), es un activo que se mantiene y se recupera al final
        $inventory = 0.0;
        $inventoryIgv = 0.0;
        foreach ($input['inventarios'] ?? [] as $item) {
            [$net, $igv] = $split((float) $item['valor'], $item);
            $inventory += $net;
            $inventoryIgv += $igv;
        }
        $investmentIgv = array_sum(array_column($initialAssets, 'igv')) + $preoperativeIgv + $inventoryIgv;
        // La garantía no es gasto: es un activo que se recupera al terminar el contrato
        $guarantees = array_sum(array_map(fn ($item) => (float) $item['valor'], $input['garantias'] ?? []));

        $month1Variable = array_sum(array_map(fn ($product) => $product['ventas'][0] * $product['cvu'], $products));
        $monthsWorkingCapital = $p['meses_capital_trabajo'] * ($month1Variable + $fixedMonthly);
        // Método del déficit acumulado máximo: lo cobrado menos los costos pagados de cada mes del año 1 (sin IGV,
        // impuestos ni préstamo), acumulado; el saldo más bajo es lo que el negocio necesita tener al empezar.
        // Las ventas al crédito entran a caja con su demora (días de cobro ÷ 30 meses)
        $salesByMonth = array_map(fn ($m) => array_sum(array_map(fn ($product) => $product['ventas'][$m] * $product['precio_sin_igv'], $products)), range(0, 11));
        // Parte de las ventas de cada mes que es al crédito (si el crédito es de un producto, su peso en el ingreso del mes)
        $creditByMonth = array_map(function ($m) use ($products, $salesByMonth, $p) {
            $credit = array_sum(array_map(fn ($product) => $product['ventas'][$m] * $product['precio_sin_igv'] * $product['ventas_credito'], $products));

            return $salesByMonth[$m] > 0 ? $credit / $salesByMonth[$m] : $p['ventas_credito'];
        }, range(0, 11));
        $deficitLag = max($creditByMonth) > 0 ? min(12.0, $p['dias_cobro'] / 30) : 0.0;
        $collectedUntil = function (float $month) use ($salesByMonth, $creditByMonth, $deficitLag): float {
            $total = 0.0;
            foreach ($salesByMonth as $i => $sales) {
                $paid = max(0.0, min(1.0, $month - $deficitLag - $i));
                $total += $sales * (1 - $creditByMonth[$i]) * ($i + 1 <= $month ? 1 : 0) + $sales * $creditByMonth[$i] * $paid;
            }

            return $total;
        };
        $accumulated = 0.0;
        $lowestAccumulated = 0.0;
        $deficitMonth = 0;
        $costsSoFar = 0.0;
        for ($m = 1; $m <= 12; $m++) {
            $costsSoFar += array_sum(array_map(fn ($product) => $product['ventas'][$m - 1] * $product['cvu'], $products)) + $fixedMonthly;
            $accumulated = $collectedUntil($m) - $costsSoFar;
            if ($accumulated < $lowestAccumulated - 0.005) {
                $lowestAccumulated = $accumulated;
                $deficitMonth = $m;
            }
        }
        $deficitWorkingCapital = -$lowestAccumulated;
        // Se toma el mayor: los meses que indicó el estudiante o el déficit acumulado
        $requiredWorkingCapital = max($monthsWorkingCapital, $deficitWorkingCapital);

        // ---------- Financiamiento ----------
        $cashContributions = array_sum(array_map(fn ($item) => (float) $item['valor'], $input['aportes'] ?? []));
        $inKindContributions = array_sum(array_map(fn ($asset) => $asset['costo'], array_filter($assets, fn ($asset) => $asset['aporte'])));
        $contributions = $cashContributions + $inKindContributions;
        $loans = array_map(fn ($loan) => [
            'concepto' => (string) $loan['concepto'],
            // Año en que se usa: 1 = al empezar; n = se recibe al cierre del año n − 1 (por ejemplo, para una ampliación)
            'anio' => max(1, (int) ($loan['anio'] ?? 1)),
            'desfase_meses' => 12 * max(0, (int) ($loan['anio'] ?? 1) - 1),
            'monto' => (float) $loan['monto'],
            'tea' => (float) $loan['tea'],
            'plazo_meses' => (int) $loan['plazo_meses'],
            'gracia_meses' => (int) ($loan['gracia_meses'] ?? 0),
            'cuota' => FinancialFormulas::loanPayment((float) $loan['monto'], (float) $loan['tea'], (int) $loan['plazo_meses']),
            'cronograma' => FinancialFormulas::loanSchedule((float) $loan['monto'], (float) $loan['tea'], (int) $loan['plazo_meses'], (int) ($loan['gracia_meses'] ?? 0)),
        ], $input['prestamos'] ?? []);
        $loans = array_values(array_filter($loans, fn ($loan) => $loan['anio'] <= $years));
        // Inicial: los que se reciben antes de empezar; los posteriores entran a la caja al cierre del año anterior
        $loanTotal = array_sum(array_map(fn ($loan) => $loan['anio'] === 1 ? $loan['monto'] : 0.0, $loans));
        $laterLoansAt = array_fill(0, $years + 1, 0.0);
        foreach ($loans as $loan) {
            if ($loan['anio'] > 1) {
                $laterLoansAt[$loan['anio'] - 1] += $loan['monto'];
            }
        }

        // Capital de trabajo: el que piden los meses indicados, pero solo hasta donde alcanza el aporte y el préstamo
        // después de la inversión fija. Así el balance, los flujos y la recuperación usan la misma cifra (no se supone
        // un aporte que el estudiante no registró). Sin datos de financiamiento, el requerido
        $fixedInvestment = $assetsTotal + $preoperative + $guarantees + $inventory + $investmentIgv;
        $workingCapital = $contributions + $loanTotal > 0
            ? min($requiredWorkingCapital, max(0.0, $contributions + $loanTotal - $fixedInvestment))
            : $requiredWorkingCapital;
        $investment = $fixedInvestment + $workingCapital;

        // Gastos preoperativos: se amortizan en partes iguales en el horizonte (la Ley del Impuesto a la Renta
        // permite hasta 10 años). Es gasto sin salida de caja, como la depreciación
        $preoperativeYears = max(1, min($years, 10));
        $preoperativeOfYear = fn (int $year) => $year <= $preoperativeYears ? $preoperative / $preoperativeYears : 0.0;

        // Intereses, amortización y cuotas de un mes (1 = primer mes de operación)
        $debtMonth = function (int $month) use ($loans): array {
            $row = ['interes' => 0.0, 'amortizacion' => 0.0, 'cuota' => 0.0];
            foreach ($loans as $loan) {
                $entry = $loan['cronograma'][$month - 1 - $loan['desfase_meses']] ?? null;
                if ($entry) {
                    $row['interes'] += $entry['interes'];
                    $row['amortizacion'] += $entry['amortizacion'];
                    $row['cuota'] += $entry['cuota'];
                }
            }

            return $row;
        };

        // ---------- Activos y su reposición ----------
        // Un activo que dura menos que el horizonte se vuelve a comprar al terminar su vida útil (al cierre de ese
        // año), al mismo costo más la inflación. Cada compra es una "unidad" que se deprecia en su propia vida útil
        $units = [];
        foreach ($assets as $i => $asset) {
            $life = max(1, (int) ceil($asset['vida_util'] - 1e-9));
            // Las compras futuras se registran al precio indicado; sus reposiciones, con la inflación desde esa compra
            for ($bought = $asset['compra']; $bought < $years; $bought += $life) {
                $factor = (1 + $p['inflacion_costos']) ** ($bought - $asset['compra']);
                $units[] = [
                    'activo' => $i,
                    'concepto' => $asset['concepto'],
                    'comprado' => $bought,
                    'nueva' => $bought === $asset['compra'] && $bought > 0,
                    'costo' => ($bought === $asset['compra'] ? $asset['costo'] : $asset['costo_reposicion']) * $factor,
                    'igv' => ($bought === $asset['compra'] ? $asset['igv'] : $asset['igv_reposicion']) * $factor,
                    'vida_util' => $asset['vida_util'],
                ];
            }
        }
        // Depreciación de una unidad en el año (en línea recta, solo durante su vida útil)
        $unitDepreciation = fn (array $unit, int $year) => $year > $unit['comprado'] && $year - $unit['comprado'] <= $unit['vida_util'] + 1e-9
            ? min(FinancialFormulas::straightLineDepreciation($unit['costo'], $unit['vida_util']), $unit['costo'] - FinancialFormulas::straightLineDepreciation($unit['costo'], $unit['vida_util']) * ($year - $unit['comprado'] - 1))
            : 0.0;
        $depreciationOfYear = fn (int $year) => array_sum(array_map(fn ($unit) => $unitDepreciation($unit, $year), $units));
        // Reposiciones del año t (se pagan al cierre del año, con su IGV)
        $replacements = array_fill(0, $years + 1, ['costo' => 0.0, 'igv' => 0.0]);
        foreach ($units as $unit) {
            if ($unit['comprado'] > 0) {
                $replacements[$unit['comprado']]['costo'] += $unit['costo'];
                $replacements[$unit['comprado']]['igv'] += $unit['igv'];
            }
        }

        // ---------- Depreciación tributaria: la que acepta SUNAT ----------
        // Cada año, como máximo la tasa del tipo de bien; y en total, no más que la depreciación contable acumulada.
        // Si la contable es mayor, el exceso no se deduce ese año (se suma a la base del impuesto) y se deduce
        // después, cuando la contable ya terminó
        $taxDepreciation = array_fill(1, $years, 0.0);
        foreach ($units as $unit) {
            $maxYearly = $unit['costo'] * FinancialFormulas::taxDepreciationRate($unit['concepto']);
            $accounting = 0.0;
            $deducted = 0.0;
            for ($year = $unit['comprado'] + 1; $year <= $years; $year++) {
                $accounting += $unitDepreciation($unit, $year);
                $deduction = max(0.0, min($maxYearly, $accounting - $deducted));
                $deducted += $deduction;
                $taxDepreciation[$year] += $deduction;
            }
        }

        // ---------- Estado de resultados del año 1 por meses ----------
        $monthly = [];
        for ($m = 1; $m <= 12; $m++) {
            $sales = array_sum(array_map(fn ($product) => $product['ventas'][$m - 1] * $product['precio_sin_igv'], $products));
            $variable = array_sum(array_map(fn ($product) => $product['ventas'][$m - 1] * $product['cvu'], $products));
            $depreciation = $depreciationOfYear(1) / 12;
            $preoperativeAmortization = $preoperativeOfYear(1) / 12;
            $operating = $sales - $variable - $fixedMonthly - $depreciation - $preoperativeAmortization;
            $debt = $debtMonth($m);
            $inputsCost = array_sum(array_map(fn ($product) => $product['ventas'][$m - 1] * $product['cvu_insumos'], $products));

            $monthly[] = [
                'mes' => $m,
                // Compras de insumos del mes (sin comisiones), para las compras al crédito
                'costo_insumos' => $inputsCost,
                ...$this->byFunction($sales, $inputsCost, $variable - $inputsCost, $byFunction, 1.0),
                'unidades' => array_sum(array_map(fn ($product) => $product['ventas'][$m - 1], $products)),
                'ventas' => $sales,
                'costo_variable' => $variable,
                'costos_fijos' => $fixedMonthly,
                'depreciacion' => $depreciation,
                'amortizacion_preoperativos' => $preoperativeAmortization,
                'utilidad_operativa' => $operating,
                'intereses' => $debt['interes'],
                'utilidad_antes_impuestos' => $operating - $debt['interes'],
                // IGV del mes: el de las ventas (débito) y el de las compras (crédito); 0 si las ventas no están afectas
                'igv_ventas' => $withIgv ? $sales * (1 - $p['ventas_exportacion']) * FinancialFormulas::law('igv') : 0.0,
                'igv_compras' => array_sum(array_map(fn ($product) => $product['ventas'][$m - 1] * $product['cvu_igv'], $products)) + $fixedIgvMonthly,
            ];
        }

        // ---------- Estado de resultados por año ----------
        $annual = [];
        $unitsFactor = 1.0;
        $priceFactor = 1.0;
        for ($year = 1; $year <= $years; $year++) {
            if ($year > 1) {
                $unitsFactor *= 1 + $this->growthOfYear($p['crecimiento_ventas'], $year);
                $priceFactor *= 1 + $this->growthOfYear($p['aumento_precio'], $year);
            }
            $costFactor = (1 + $p['inflacion_costos']) ** ($year - 1);
            // Tipo de cambio: la parte de las ventas y de los insumos en dólares cambia en soles con la variación
            // anual esperada del tipo de cambio (el año 1, al tipo de cambio de hoy)
            $fx = (1 + $p['variacion_tipo_cambio']) ** ($year - 1);
            $salesFx = 1 + $p['ventas_dolares'] * ($fx - 1);
            $inputsFx = 1 + $p['compras_dolares'] * ($fx - 1);
            // Los costos suben con la inflación; el precio, solo si se indicó un aumento (supuesto que se declara)
            // Año 1: lo atendido mes a mes; los siguientes: la demanda crece y se le aplica el tope de capacidad
            $share = $servedShare($unitsFactor, $capacityOf($year));
            $unitsOf = fn ($product) => $year === 1
                ? $product['unidades_anio1']
                : ($product['entero'] ? round($product['demanda_anio1'] * $unitsFactor * $share) : $product['demanda_anio1'] * $unitsFactor * $share);
            $demandOfYear = array_sum(array_map(fn ($product) => $product['entero'] ? round($product['demanda_anio1'] * $unitsFactor) : $product['demanda_anio1'] * $unitsFactor, $products));

            $sales = array_sum(array_map(fn ($product) => $unitsOf($product) * $product['precio_sin_igv'], $products)) * $priceFactor * $salesFx;
            $variable = array_sum(array_map(fn ($product) => $unitsOf($product) * ($product['cvu_insumos'] * $costFactor * $inputsFx + $product['comision'] * $priceFactor * $salesFx), $products));
            // Puestos contratados después: desde su año, con la misma inflación que los demás costos
            $laterOfYear = array_filter($laterPayroll, fn ($x) => $x['desde_anio'] <= $year);
            $laterAnnual = array_sum(array_column($laterOfYear, 'total'));
            $byFunctionOfYear = $byFunction;
            foreach ($laterOfYear as $x) {
                $byFunctionOfYear[$x['funcion']] += $x['total'] / 12;
            }
            $fixed = ($fixedMonthly * 12 + $laterAnnual) * $costFactor;
            $purchasesIgv = array_sum(array_map(fn ($product) => $unitsOf($product) * ($product['cvu_insumos_igv'] * $costFactor * $inputsFx + $product['comision_igv'] * $priceFactor * $salesFx), $products)) + $fixedIgvMonthly * 12 * $costFactor;
            $depreciation = $depreciationOfYear($year);
            $preoperativeAmortization = $preoperativeOfYear($year);
            $operating = $sales - $variable - $fixed - $depreciation - $preoperativeAmortization;

            $interest = 0.0;
            $amortization = 0.0;
            for ($m = 12 * ($year - 1) + 1; $m <= 12 * $year; $m++) {
                $debt = $debtMonth($m);
                $interest += $debt['interes'];
                $amortization += $debt['amortizacion'];
            }

            $inputsCost = array_sum(array_map(fn ($product) => $unitsOf($product) * $product['cvu_insumos'], $products)) * $costFactor * $inputsFx;
            $annual[] = [
                'anio' => $year,
                'factor_tipo_cambio' => $fx,
                'costo_insumos' => $inputsCost,
                ...$this->byFunction($sales, $inputsCost, $variable - $inputsCost, $byFunctionOfYear, 12 * $costFactor),
                'unidades' => array_sum(array_map($unitsOf, $products)),
                // Demanda proyectada y lo que no se atiende por falta de capacidad
                'unidades_demanda' => $demandOfYear,
                'unidades_no_atendidas' => max(0.0, $demandOfYear - array_sum(array_map($unitsOf, $products))),
                'ventas' => $sales,
                'costo_variable' => $variable,
                'costos_fijos' => $fixed,
                'depreciacion' => $depreciation,
                'amortizacion_preoperativos' => $preoperativeAmortization,
                'utilidad_operativa' => $operating,
                'intereses' => $interest,
                'utilidad_antes_impuestos' => $operating - $interest,
                'amortizacion' => $amortization,
                'igv_ventas' => $withIgv ? $sales * (1 - $p['ventas_exportacion']) * FinancialFormulas::law('igv') : 0.0,
                'igv_compras' => $purchasesIgv,
                'reposicion_activos' => $replacements[$year]['costo'] + $replacements[$year]['igv'],
            ];
        }

        // ---------- Impuesto a la renta con compensación de pérdidas de años anteriores ----------
        // Estado de resultados (y flujo financiero): sobre la utilidad antes de impuestos.
        // Flujo económico: sobre la utilidad operativa, como si no hubiera deuda
        // La depreciación contable que supera la tributaria se suma a la base (y se resta cuando se deduce después).
        // En el RER y el Nuevo RUS el impuesto sale de los ingresos de cada mes (los de los años siguientes, con la
        // misma estacionalidad del año 1)
        $monthlySalesOf = fn (array $row) => array_map(
            fn ($month) => $annual[0]['ventas'] > 0 ? $month['ventas'] * $row['ventas'] / $annual[0]['ventas'] : 0.0,
            $monthly
        );
        // Régimen de cada año: el elegido; si las ventas de un año superan su tope, desde ese año pasa al siguiente
        // (RER → MYPE Tributario → Régimen General) y no vuelve. El Nuevo RUS no cambia solo: pasar a otro régimen
        // supone cobrar IGV, así que se avisa al estudiante
        $regimeOfYear = [];
        $regimeChanges = [];
        $current = $p['regimen_tributario'];
        $ladder = ['RER', 'MYPE', 'GENERAL'];
        foreach ($annual as $i => $row) {
            if ($i > 0 && in_array($current, $ladder, true)) {
                $before = $current;
                $peak = max($monthlySalesOf($row) ?: [0.0]);
                while ($current !== 'GENERAL' && FinancialFormulas::regimeIneligibility($current, $row['ventas'], $peak, $p['uit']) !== null) {
                    $current = $ladder[array_search($current, $ladder, true) + 1];
                }
                if ($current !== $before) {
                    $regimeChanges[] = ['anio' => $row['anio'], 'de' => $before, 'a' => $current];
                }
            }
            $regimeOfYear[$row['anio']] = $current;
        }
        $revenueOfYear = fn (int $year) => FinancialFormulas::isRevenueRegime($regimeOfYear[$year]);
        foreach ($annual as &$row) {
            $row['regimen'] = $regimeOfYear[$row['anio']];
            $row['depreciacion_tributaria'] = $taxDepreciation[$row['anio']];
            $row['ajuste_depreciacion'] = $revenueOfYear($row['anio']) ? 0.0 : $row['depreciacion'] - $row['depreciacion_tributaria'];
        }
        unset($row);
        $taxOf = fn (string $regime, float $base, array $row) => FinancialFormulas::regimeTax($regime, $base, $monthlySalesOf($row), $p['uit']);

        $taxable = FinancialFormulas::lossCarryforward(array_map(fn ($row) => $row['utilidad_antes_impuestos'] + $row['ajuste_depreciacion'], $annual));
        $taxableOperating = FinancialFormulas::lossCarryforward(array_map(fn ($row) => $row['utilidad_operativa'] + $row['ajuste_depreciacion'], $annual));
        // Con cambio de régimen, las pérdidas de los años en RER no se compensan en los años siguientes
        $chargedTaxable = $regimeChanges ? FinancialFormulas::lossCarryforward(array_map(fn ($row) => $revenueOfYear($row['anio']) ? 0.0 : $row['utilidad_antes_impuestos'] + $row['ajuste_depreciacion'], $annual)) : $taxable;
        $chargedOperating = $regimeChanges ? FinancialFormulas::lossCarryforward(array_map(fn ($row) => $revenueOfYear($row['anio']) ? 0.0 : $row['utilidad_operativa'] + $row['ajuste_depreciacion'], $annual)) : $taxableOperating;
        // Participación de los trabajadores en las utilidades: obligatoria con más de 20 trabajadores en planilla (en
        // el MYPE Tributario y el General). Es un porcentaje de la renta antes del impuesto, que la reduce
        $workersOf = fn (int $year) => $p['regimen_laboral'] === 'SIN_PLANILLA' ? 0.0
            : array_sum(array_map(fn ($x) => (int) ($x['desde_anio'] ?? 1) <= $year ? (float) ($x['cantidad'] ?? 1) : 0.0, $input['puestos'] ?? []));
        $pendingShare = 0.0;
        $pendingShareOperating = 0.0;
        $profitShareOf = fn (int $year, string $regime) => $workersOf($year) > 20 && in_array($regime, ['MYPE', 'GENERAL'], true) ? $p['participacion_trabajadores'] : 0.0;
        foreach ($annual as $i => &$row) {
            $revenueYear = $revenueOfYear($row['anio']);
            $shareRate = $profitShareOf($row['anio'], $row['regimen']);
            $row['participacion_trabajadores'] = $shareRate * max(0.0, $chargedTaxable[$i]['base']);
            $row['participacion_operativa'] = $shareRate * max(0.0, $chargedOperating[$i]['base']);
            $row['perdida_compensada'] = $revenueYear ? 0.0 : $chargedTaxable[$i]['compensada'];
            $row['base_imponible'] = $revenueYear ? null : $chargedTaxable[$i]['base'] - $row['participacion_trabajadores'];
            $row['impuesto_renta'] = $taxOf($row['regimen'], $chargedTaxable[$i]['base'] - $row['participacion_trabajadores'], $row);
            $row['utilidad_neta'] = $row['utilidad_antes_impuestos'] - $row['participacion_trabajadores'] - $row['impuesto_renta'];
            $row['impuesto_operativo'] = $taxOf($row['regimen'], $chargedOperating[$i]['base'] - $row['participacion_operativa'], $row);
            // La participación del año se paga al año siguiente (tras la declaración anual); la del último año,
            // dentro del horizonte. Al cierre queda como pasivo
            $lastYear = $row['anio'] === $years;
            $row['participacion_pagada'] = $pendingShare + ($lastYear ? $row['participacion_trabajadores'] : 0.0);
            $row['participacion_operativa_pagada'] = $pendingShareOperating + ($lastYear ? $row['participacion_operativa'] : 0.0);
            $pendingShare = $lastYear ? 0.0 : $row['participacion_trabajadores'];
            $pendingShareOperating = $lastYear ? 0.0 : $row['participacion_operativa'];
            $row['participacion_por_pagar'] = $pendingShare;
        }
        unset($row);

        // Comparación de regímenes: el impuesto que pagaría el negocio en cada uno al que puede acogerse
        $maxAnnualSales = max(array_column($annual, 'ventas'));
        $maxMonthlySales = max(array_map(fn ($row) => max($monthlySalesOf($row) ?: [0.0]), $annual));
        $regimes = [];
        foreach (['NRUS', 'RER', 'MYPE', 'GENERAL'] as $regime) {
            $reason = FinancialFormulas::regimeIneligibility($regime, $maxAnnualSales, $maxMonthlySales, $p['uit']);
            $byYear = $reason !== null ? [] : array_map(
                fn ($row, $i) => $taxOf($regime, FinancialFormulas::isRevenueRegime($regime) ? 0.0 : $taxable[$i]['base'], $row),
                $annual,
                array_keys($annual)
            );
            $regimes[$regime] = [
                'califica' => $reason === null,
                'motivo' => $reason,
                'impuesto_anio1' => $byYear[0] ?? null,
                'impuesto_total' => $byYear ? array_sum($byYear) : null,
                'elegido' => $regime === $p['regimen_tributario'],
            ];
        }

        // ---------- Pago del impuesto: pagos a cuenta cada mes y el saldo con la declaración anual ----------
        // Durante el año se paga un porcentaje de los ingresos de cada mes; el saldo (impuesto del año menos esos
        // pagos) se paga al año siguiente, así que al cierre queda como impuesto por pagar (o a favor, si se pagó de
        // más). El saldo del último año se paga dentro del horizonte, al cerrar el proyecto
        $advanceRateOf = fn (float $annualSales, string $regime) => FinancialFormulas::advanceTaxRate($regime, $annualSales, $p['uit']);
        $pending = 0.0;
        $pendingOperating = 0.0;
        foreach ($annual as $i => &$row) {
            // RER y Nuevo RUS: lo que se paga cada mes es el impuesto mismo (no queda saldo)
            $revenueYear = $revenueOfYear($row['anio']);
            $row['tasa_pagos_a_cuenta'] = $revenueYear
                ? ($row['ventas'] > 0 ? $row['impuesto_renta'] / $row['ventas'] : 0.0)
                : $advanceRateOf($row['ventas'], $row['regimen']);
            $row['pagos_a_cuenta'] = $revenueYear ? $row['impuesto_renta'] : $row['tasa_pagos_a_cuenta'] * $row['ventas'];
            $last = $row['anio'] === $years;

            $newPending = $last ? 0.0 : $row['impuesto_renta'] - $row['pagos_a_cuenta'];
            $row['impuesto_pagado'] = $row['impuesto_renta'] - ($newPending - $pending);
            $row['impuesto_por_pagar'] = $newPending;
            $pending = $newPending;

            $newPendingOperating = $last ? 0.0 : $row['impuesto_operativo'] - $row['pagos_a_cuenta'];
            $row['impuesto_operativo_pagado'] = $row['impuesto_operativo'] - ($newPendingOperating - $pendingOperating);
            $pendingOperating = $newPendingOperating;
        }
        unset($row);

        // ---------- IGV: crédito fiscal de la inversión ----------
        // Lo que se cobra de IGV en las ventas y se paga en las compras de operación se entrega a SUNAT por la
        // diferencia: no es ingreso ni gasto. El IGV de la inversión (y de las reposiciones) sí sale de caja al
        // comprar, y se recupera porque se descuenta del IGV que habría que pagar en los meses siguientes. Si en un
        // periodo las compras tienen más IGV que las ventas, el saldo a favor crece
        $igvBalance = $investmentIgv;
        $monthlyIgv = [];
        foreach ($monthly as $row) {
            $used = min($igvBalance, $row['igv_ventas'] - $row['igv_compras']);
            $igvBalance -= $used;
            $monthlyIgv[$row['mes']] = $used;
        }
        foreach ($annual as $i => &$row) {
            if ($i === 0) {
                $row['igv_recuperado'] = array_sum($monthlyIgv);
            } else {
                $row['igv_recuperado'] = min($igvBalance, $row['igv_ventas'] - $row['igv_compras']);
                $igvBalance -= $row['igv_recuperado'];
            }
            // Saldo a favor del exportador: SUNAT devuelve el IGV de las compras que no se pudo descontar, hasta el
            // IGV que correspondería a las exportaciones del año (se pide al cierre del año)
            $refund = $p['ventas_exportacion'] > 0 ? max(0.0, min($igvBalance, $row['ventas'] * $p['ventas_exportacion'] * FinancialFormulas::law('igv'))) : 0.0;
            $igvBalance -= $refund;
            $row['igv_devuelto_exportacion'] = $refund;
            $row['igv_recuperado'] += $refund;
            if ($i === 0) {
                $monthlyIgv[12] += $refund;
            }
            // El IGV de la reposición (al cierre del año) se recupera desde el año siguiente
            $igvBalance += $replacements[$row['anio']]['igv'];
            $row['igv_saldo_a_favor'] = $igvBalance;
        }
        unset($row);

        // ---------- Flujos de caja por año ----------
        // Valor residual: lo que falta depreciar de la última compra de cada activo al terminar el horizonte
        $latestUnits = [];
        foreach ($units as $unit) {
            $latestUnits[$unit['activo']] = $unit;
        }
        $bookValue = function (array $unit, int $year) use ($unitDepreciation): float {
            $accumulated = 0.0;
            for ($t = $unit['comprado'] + 1; $t <= $year; $t++) {
                $accumulated += $unitDepreciation($unit, $t);
            }

            return max($unit['costo'] - $accumulated, 0.0);
        };
        $residual = $p['recuperar_residual']
            ? array_sum(array_map(fn ($unit) => $bookValue($unit, $years), $latestUnits))
            : 0.0;
        // La garantía se recupera siempre al final; el capital de trabajo, el valor residual y el saldo a favor del
        // IGV, si así se indicó
        $recovery = ($p['recuperar_residual'] ? $workingCapital + $residual + $igvBalance + $inventory : 0.0) + $guarantees;

        // ---------- Detracciones del IGV ----------
        // En los servicios sujetos, el cliente deposita un porcentaje del total facturado (con IGV) en la cuenta de
        // detracciones del negocio en el Banco de la Nación. Ese dinero solo sirve para pagar impuestos (aquí: el
        // IGV del periodo y el impuesto a la renta); lo que sobra queda inmovilizado y se libera al final del horizonte
        // La exportación no lleva detracción. El fondo también paga EsSalud (no el SIS, que no administra SUNAT)
        $detractionOf = fn (float $sales, float $igv) => $p['ventas_detraccion'] * $p['detraccion_tasa'] * ($sales * (1 - $p['ventas_exportacion']) + $igv);
        $essaludOf = fn (int $year) => in_array($p['regimen_laboral'], ['SIN_PLANILLA', 'MICRO_SIS'], true) ? 0.0
            : (array_sum(array_column($payroll, 'essalud')) + array_sum(array_map(fn ($x) => $x['desde_anio'] <= $year ? $x['essalud'] : 0.0, $laterPayroll)))
                * (1 + $p['inflacion_costos']) ** ($year - 1);
        $monthlyDetraction = [0 => 0.0];
        // Impuesto que se paga en un mes del año 1: en el Nuevo RUS, la cuota fija de la categoría de ese mes (no se reparte
        // según las ventas); en los demás regímenes, la tasa de los pagos a cuenta (o del RER) sobre las ventas del mes
        $monthlyTaxOf = fn (array $month) => strtoupper((string) ($annual[0]['regimen'] ?? '')) === 'NRUS'
            ? FinancialFormulas::nrusFee((float) $month['ventas'])
            : $annual[0]['tasa_pagos_a_cuenta'] * $month['ventas'];
        $held = 0.0;
        foreach ($monthly as $row) {
            $taxes = max(0.0, $row['igv_ventas'] - $row['igv_compras'] - $monthlyIgv[$row['mes']]) + $monthlyTaxOf($row) + $essaludOf(1) / 12;
            $held = max(0.0, $held + $detractionOf($row['ventas'], $row['igv_ventas']) - $taxes);
            $monthlyDetraction[$row['mes']] = $held;
        }
        $previousHeld = 0.0;
        foreach ($annual as $i => &$row) {
            if ($i > 0) {
                $taxes = max(0.0, $row['igv_ventas'] - $row['igv_compras'] - $row['igv_recuperado']) + $row['impuesto_pagado'] + $essaludOf($row['anio']);
                $held = max(0.0, $held + $detractionOf($row['ventas'], $row['igv_ventas']) - $taxes);
            }
            $row['detracciones'] = $p['detraccion_tasa'] > 0 ? $detractionOf($row['ventas'], $row['igv_ventas']) : 0.0;
            $row['saldo_detracciones'] = $held;
            $row['variacion_detracciones'] = $held - $previousHeld;
            $previousHeld = $held;
        }
        unset($row);

        // ---------- Ventas al crédito: cuentas por cobrar ----------
        // Una parte de las ventas se cobra después (días de cobro ÷ 30 meses). Al cierre de cada mes queda por cobrar
        // esa parte de las ventas de los últimos meses; lo que crece la cuenta por cobrar no entra a caja ese periodo.
        // Al terminar el horizonte se cobra lo pendiente (si se recupera el capital de trabajo)
        $lag = min(12.0, $p['dias_cobro'] / 30);
        // Con la parte al crédito de cada mes (la misma estacionalidad los años siguientes)
        $receivableAt = function (array $sales, int $month) use ($creditByMonth, $lag): float {
            if (max($creditByMonth) <= 0 || $lag <= 0) {
                return 0.0;
            }
            $credit = fn (int $i) => $i >= 0 ? ($sales[$i] ?? 0.0) * $creditByMonth[$i % 12] : 0.0;
            $full = (int) floor($lag);
            $total = 0.0;
            for ($k = 0; $k < $full; $k++) {
                $total += $credit($month - 1 - $k);
            }

            return $total + ($lag - $full) * $credit($month - 1 - $full);
        };
        // El cliente debe el precio con IGV: la cuenta por cobrar es la venta más su IGV (el IGV se declara al vender,
        // aunque no se haya cobrado)
        $monthlyGross = array_map(fn ($row) => $row['ventas'] + $row['igv_ventas'], $monthly);
        $monthlyReceivable = [0 => 0.0];
        foreach ($monthly as $row) {
            $monthlyReceivable[$row['mes']] = $receivableAt($monthlyGross, $row['mes']);
        }
        $previousReceivable = 0.0;
        foreach ($annual as $i => &$row) {
            $grossFactor = $row['ventas'] > 0 ? 1 + $row['igv_ventas'] / $row['ventas'] : 1.0;
            $row['cuentas_por_cobrar'] = $i === 0 ? $monthlyReceivable[12] : $receivableAt(array_map(fn ($x) => $x * $grossFactor, $monthlySalesOf($row)), 12);
            $row['variacion_cuentas_por_cobrar'] = $row['cuentas_por_cobrar'] - $previousReceivable;
            $previousReceivable = $row['cuentas_por_cobrar'];
        }
        unset($row);
        $receivableRecovery = $p['recuperar_residual'] ? $previousReceivable : 0.0;

        // ---------- Compras al crédito: cuentas por pagar ----------
        // Si el proveedor da plazo, una parte de los insumos se paga después (días de pago ÷ 30 meses): lo que crece
        // la deuda con proveedores queda en caja ese periodo. Lo pendiente se paga al terminar el horizonte
        $payableAt = function (array $purchases, int $month) use ($p): float {
            $share = $p['compras_credito'];
            $lag = min(12.0, $p['dias_pago'] / 30);
            if ($share <= 0 || $lag <= 0) {
                return 0.0;
            }
            $full = (int) floor($lag);
            $total = 0.0;
            for ($k = 0; $k < $full; $k++) {
                $total += $purchases[$month - 1 - $k] ?? 0.0;
            }

            return $share * ($total + ($lag - $full) * ($purchases[$month - 1 - $full] ?? 0.0));
        };
        $monthlyPurchases = array_column($monthly, 'costo_insumos');
        $monthlyPayable = [0 => 0.0];
        foreach ($monthly as $row) {
            $monthlyPayable[$row['mes']] = $payableAt($monthlyPurchases, $row['mes']);
        }
        $previousPayable = 0.0;
        foreach ($annual as $i => &$row) {
            $scale = $annual[0]['costo_insumos'] > 0 ? $row['costo_insumos'] / $annual[0]['costo_insumos'] : 0.0;
            $row['cuentas_por_pagar'] = $i === 0 ? $monthlyPayable[12] : $payableAt(array_map(fn ($x) => $x * $scale, $monthlyPurchases), 12);
            $row['variacion_cuentas_por_pagar'] = $row['cuentas_por_pagar'] - $previousPayable;
            $previousPayable = $row['cuentas_por_pagar'];
        }
        unset($row);

        $economic = [-$investment];
        $financial = [-$investment + $loanTotal];
        foreach ($annual as $row) {
            $last = $row['anio'] === $years ? $recovery + $receivableRecovery - $previousPayable + $previousHeld : 0.0;
            // Depreciación y amortización de preoperativos no son salida de caja; el impuesto, el que se paga en el
            // año; la reposición de activos sí sale de caja; el IGV de la inversión vuelve a medida que se recupera;
            // lo vendido al crédito entra cuando se cobra
            $cashAdjustments = $row['igv_recuperado'] - $row['reposicion_activos'] - $row['variacion_cuentas_por_cobrar'] + $row['variacion_cuentas_por_pagar'] - $row['variacion_detracciones'] + $last;
            $economic[] = $row['utilidad_operativa'] - $row['participacion_operativa_pagada'] - $row['impuesto_operativo_pagado'] + $row['depreciacion'] + $row['amortizacion_preoperativos'] + $cashAdjustments;
            // Un préstamo posterior entra al cierre del año anterior a su uso
            $financial[] = $row['utilidad_antes_impuestos'] - $row['participacion_pagada'] - $row['impuesto_pagado'] + $row['depreciacion'] + $row['amortizacion_preoperativos'] - $row['amortizacion'] + $cashAdjustments + $laterLoansAt[$row['anio']];
        }

        // ---------- Flujo del año 1 por meses (caja: sin depreciación ni amortización) ----------
        // Cada mes, el pago a cuenta del impuesto sobre sus ingresos; el saldo se paga al año siguiente (en un
        // horizonte de un solo año, en el mes 12)
        $monthlyCash = [['mes' => 0, 'economico' => -$investment, 'financiero' => -$investment + $loanTotal]];
        foreach ($monthly as $row) {
            $operatingCash = $row['ventas'] - $row['costo_variable'] - $row['costos_fijos'] + $monthlyIgv[$row['mes']]
                - ($monthlyReceivable[$row['mes']] - $monthlyReceivable[$row['mes'] - 1])
                + ($monthlyPayable[$row['mes']] - $monthlyPayable[$row['mes'] - 1])
                - ($monthlyDetraction[$row['mes']] - $monthlyDetraction[$row['mes'] - 1]);
            $debt = $debtMonth($row['mes']);
            $advance = $monthlyTaxOf($row);
            $settle = $row['mes'] === 12 && $years === 1;
            $monthlyCash[] = [
                'mes' => $row['mes'],
                'pago_a_cuenta' => $advance,
                'economico' => $operatingCash - $advance - ($settle ? $annual[0]['impuesto_operativo'] - $annual[0]['pagos_a_cuenta'] : 0.0),
                'financiero' => $operatingCash - $debt['cuota'] - $advance - ($settle ? $annual[0]['impuesto_renta'] - $annual[0]['pagos_a_cuenta'] : 0.0),
            ];
        }

        // ---------- Punto de equilibrio (mensual, año 1) ----------
        // Costos fijos totales del mes: los de operación (con la planilla), la depreciación, la amortización de
        // preoperativos y los intereses del año 1. Así, en el equilibrio la utilidad antes de impuestos es cero
        $breakEvenCosts = [
            'operacion' => $fixedMonthly,
            'depreciacion' => $annual[0]['depreciacion'] / 12,
            'amortizacion_preoperativos' => $annual[0]['amortizacion_preoperativos'] / 12,
            'intereses' => $annual[0]['intereses'] / 12,
        ];
        $breakEvenCosts['total'] = array_sum($breakEvenCosts);
        $breakEven = FinancialFormulas::breakEven($breakEvenCosts['total'], array_map(fn ($product) => [
            'precio' => $product['precio_sin_igv'],
            'cvu' => $product['cvu'],
            'participacion' => $product['unidades_anio1'],
        ], $products));
        $averageMonthlyUnits = array_sum(array_column($products, 'unidades_anio1')) / 12;
        // No se vende una fracción de unidad: se redondea hacia arriba
        $breakEvenRounded = $breakEven['existe'] ? (int) ceil($breakEven['unidades'] - 1e-9) : null;
        // Punto de equilibrio de caja: sin la depreciación ni la amortización, que no son salida de dinero, y con la
        // devolución del capital de los préstamos (la cuota completa sale de la caja, no solo sus intereses)
        $principalMonthly = array_sum(array_map(fn ($month) => $debtMonth($month)['amortizacion'], range(1, 12))) / 12;
        $cashCosts = $breakEvenCosts['total'] - $breakEvenCosts['depreciacion'] - $breakEvenCosts['amortizacion_preoperativos'] + $principalMonthly;
        $cashBreakEven = $breakEven['existe'] && $breakEven['margen_ponderado'] > 0
            ? $cashCosts / $breakEven['margen_ponderado']
            : null;
        $unitsYear1 = array_sum(array_column($products, 'unidades_anio1')) ?: 1;
        $averagePrice = array_sum(array_map(fn ($product) => $product['precio_sin_igv'] * $product['unidades_anio1'] / $unitsYear1, $products));

        // ---------- Tasa de descuento ----------
        // Con el costo del capital propio, el sistema calcula la tasa: WACC (con escudo fiscal) o el mismo COK.
        // Sin él, se usa la tasa que dio el estudiante
        $useEconomic = strtoupper($p['tipo_tasa']) !== 'COK';
        $flows = $useEconomic ? $economic : $financial;
        // Recuperación: si la inversión se recupera dentro del año 1, se cuenta con el flujo de cada mes (las ventas
        // cambian por temporada; el cálculo anual supondría un flujo igual todos los meses). Si no, con el anual
        $monthlyFlows = array_column($monthlyCash, $useEconomic ? 'economico' : 'financiero');
        $payback = function (?float $annualRate) use ($flows, $monthlyFlows): array {
            $monthlyRate = $annualRate === null ? null : (1 + $annualRate) ** (1 / 12) - 1;
            $months = FinancialFormulas::payback($monthlyFlows, $monthlyRate);

            return $months !== null
                ? ['valor' => $months / 12, 'base' => 'mensual']
                : ['valor' => FinancialFormulas::payback($flows, $annualRate), 'base' => 'anual'];
        };
        $costOfDebt = $loanTotal > 0
            ? array_sum(array_map(fn ($loan) => $loan['anio'] === 1 ? $loan['monto'] * $loan['tea'] : 0.0, $loans)) / $loanTotal
            : 0.0;
        $shieldRate = FinancialFormulas::shieldTaxRate($p['regimen_tributario']);
        $wacc = null;

        if ($p['costo_capital_propio'] !== null) {
            $rate = $useEconomic
                ? FinancialFormulas::wacc($contributions, $loanTotal, $p['costo_capital_propio'], $costOfDebt, $shieldRate)
                : $p['costo_capital_propio'];
            if ($useEconomic) {
                $wacc = [
                    'aporte' => $contributions,
                    'deuda' => $loanTotal,
                    'costo_capital_propio' => $p['costo_capital_propio'],
                    'costo_deuda' => $costOfDebt,
                    'impuesto' => $shieldRate,
                    'wacc' => $rate,
                ];
            }
        } else {
            $rate = $p['tasa_descuento'];
        }

        // ---------- Capacidad: el mes de mayor venta de cada año frente a la capacidad mensual ----------
        // Sobre la demanda (antes del tope): el mes de mayor demanda y las unidades que no se atienden
        $capacityCheck = null;
        if ($monthlyCapacity > 0) {
            $peakDemand1 = max($demandByMonth);
            $byYear = array_map(fn ($row) => [
                'anio' => $row['anio'],
                'mes_maximo' => $demandYear1 > 0 ? $peakDemand1 * $row['unidades_demanda'] / $demandYear1 : 0.0,
                'promedio_mensual' => $row['unidades_demanda'] / 12,
                'capacidad' => $capacityOf($row['anio']),
                'uso' => $demandYear1 > 0 ? $peakDemand1 * $row['unidades_demanda'] / $demandYear1 / $capacityOf($row['anio']) : 0.0,
                'no_atendidas' => $row['unidades_no_atendidas'],
            ], $annual);
            $capacityCheck = [
                'mensual' => $monthlyCapacity,
                'almacenable' => $p['ventas_almacenables'],
                // [año desde el que rige => capacidad mensual] de las ampliaciones
                'ampliaciones' => $expansions,
                'anios' => $byYear,
                // Años en que se deja de atender demanda (con lo almacenable, solo si la del año supera la capacidad)
                'anios_excedidos' => array_values(array_filter($byYear, fn ($y) => $y['no_atendidas'] > 0.005)),
                'no_atendidas_total' => array_sum(array_column($byYear, 'no_atendidas')),
            ];
        }

        // ---------- Balance general al inicio (año 0) y al cierre de cada año ----------
        // Caja: lo que queda del aporte y el préstamo después de la inversión fija (el capital de trabajo, o lo que
        // falte para cubrirla) y, cada año, la utilidad antes de impuestos menos el impuesto pagado, más la depreciación
        // y la amortización de preoperativos, menos lo amortizado de la deuda. El impuesto del año que se paga al año
        // siguiente es un pasivo. Así el balance cuadra: activo = pasivo + patrimonio
        // Saldo de la deuda en un mes; con $receivedBy, solo de los préstamos ya recibidos en ese mes
        $debtAt = function (int $month, ?int $receivedBy = null) use ($loans): float {
            $total = 0.0;
            foreach ($loans as $loan) {
                if ($receivedBy !== null && $loan['desfase_meses'] > $receivedBy) {
                    continue;
                }
                $total += match (true) {
                    $month < $loan['desfase_meses'] => 0.0,
                    $month === $loan['desfase_meses'] => $loan['monto'],
                    default => $loan['cronograma'][$month - 1 - $loan['desfase_meses']]['saldo_final'] ?? 0.0,
                };
            }

            return $total;
        };
        $cash = $contributions + $loanTotal - $assetsTotal - $preoperative - $guarantees - $inventory - $investmentIgv;
        $initialCash = $cash;
        $accumulatedPreoperative = 0.0;
        $retained = 0.0;
        $taxPending = 0.0;
        $balance = [];
        // Reserva legal (S.A. y S.A.C.): el 10 % de la utilidad neta de cada año, hasta llegar al 20 % del capital.
        // Dividendos: la parte de la utilidad (después de la reserva) que se reparte a los socios; la junta la acuerda
        // y se paga al año siguiente, si la caja alcanza. El socio paga una retención (5 %) sobre lo que recibe
        $withReserve = in_array($p['tipo_empresa'], ['SAC', 'SA'], true);
        $distributes = $p['reparto_utilidades'] > 0 && $p['tipo_empresa'] !== 'PERSONA_NATURAL';
        $reserve = 0.0;
        $pendingDividend = 0.0;
        $paidDividends = 0.0;
        $dividends = [];
        for ($year = 0; $year <= $years; $year++) {
            if ($year > 0) {
                $row = $annual[$year - 1];
                $cash += $row['utilidad_antes_impuestos'] - $row['participacion_pagada'] - $row['impuesto_pagado'] + $row['depreciacion'] + $row['amortizacion_preoperativos'] - $row['amortizacion'];
                $cash += $row['igv_recuperado'] - $row['reposicion_activos'] - $row['variacion_cuentas_por_cobrar'] + $row['variacion_cuentas_por_pagar'] - $row['variacion_detracciones'] + $laterLoansAt[$year];
                $accumulatedPreoperative += $row['amortizacion_preoperativos'];
                $retained += $row['utilidad_neta'];
                $taxPending = $row['impuesto_por_pagar'];

                // Dividendo acordado el año anterior: se paga ahora, hasta donde alcance la caja
                $paid = min($pendingDividend, max(0.0, $cash));
                $cash -= $paid;
                $paidDividends += $paid;
                $reserveAdd = $withReserve ? max(0.0, min(0.10 * $row['utilidad_neta'], 0.20 * $contributions - $reserve)) : 0.0;
                $reserve += $reserveAdd;
                $free = $retained - $reserve - $paidDividends;
                $pendingDividend = $distributes ? $p['reparto_utilidades'] * max(0.0, min($row['utilidad_neta'] - $reserveAdd, $free)) : 0.0;
                if ($withReserve || $distributes) {
                    $dividends[] = [
                        'anio' => $year,
                        'reserva_legal' => $reserveAdd,
                        // Acordado con la utilidad de este año (se paga el año siguiente)
                        'dividendo_acordado' => $year < $years ? $pendingDividend : 0.0,
                        'dividendo_pagado' => $paid,
                        'retencion' => $paid * FinancialFormulas::law('dividendos'),
                        'neto_socios' => $paid * (1 - FinancialFormulas::law('dividendos')),
                    ];
                }
            }
            $debt = $debtAt(12 * $year);
            // Activos en uso al cierre: la última compra de cada uno (la anterior ya se depreció del todo y se dio de baja)
            $inUse = [];
            foreach ($units as $unit) {
                if ($unit['comprado'] <= $year) {
                    $inUse[$unit['activo']] = $unit;
                }
            }
            $fixedCost = array_sum(array_column($inUse, 'costo'));
            $fixedNet = array_sum(array_map(fn ($unit) => $bookValue($unit, $year), $inUse));
            $accumulatedDepreciation = $fixedCost - $fixedNet;
            $igvCredit = $year === 0 ? $investmentIgv : $annual[$year - 1]['igv_saldo_a_favor'];
            $preoperativeNet = $preoperative - $accumulatedPreoperative;
            $taxPayable = max($taxPending, 0.0);
            $taxCredit = max(-$taxPending, 0.0);
            $receivable = $year === 0 ? 0.0 : $annual[$year - 1]['cuentas_por_cobrar'];
            $payable = $year === 0 ? 0.0 : $annual[$year - 1]['cuentas_por_pagar'];
            $shareOwed = $year === 0 ? 0.0 : $annual[$year - 1]['participacion_por_pagar'];
            $held = $year === 0 ? 0.0 : $annual[$year - 1]['saldo_detracciones'];
            $totalAssets = $cash + $held + $receivable + $inventory + $fixedNet + $preoperativeNet + $guarantees + $taxCredit + $igvCredit;

            $balance[] = [
                'anio' => $year,
                'caja' => $cash,
                'cuentas_por_cobrar' => $receivable,
                // Fondos de la cuenta de detracciones que aún no se usaron para pagar impuestos
                'detracciones' => $held,
                'inventario' => $inventory,
                'activos_fijos' => $fixedCost,
                'depreciacion_acumulada' => $accumulatedDepreciation,
                'activos_fijos_netos' => $fixedNet,
                // Lo que falta amortizar de los gastos preoperativos
                'preoperativos' => $preoperativeNet,
                'amortizacion_acumulada_preoperativos' => $accumulatedPreoperative,
                'garantias' => $guarantees,
                'impuesto_a_favor' => $taxCredit,
                'igv_a_favor' => $igvCredit,
                'activo_total' => $totalAssets,
                // Lo que se amortiza en los 12 meses siguientes es la parte corriente de la deuda
                // (de los préstamos ya recibidos: uno que llega después no es deuda de este año)
                'deuda_corriente' => $debt - $debtAt(12 * ($year + 1), 12 * $year),
                'deuda' => $debt,
                'impuesto_por_pagar' => $taxPayable,
                'cuentas_por_pagar' => $payable,
                'participacion_por_pagar' => $shareOwed,
                'capital' => $contributions,
                'reserva_legal' => $reserve,
                // Utilidades de todos los años menos la reserva y los dividendos pagados
                'resultados_acumulados' => $retained - $reserve - $paidDividends,
                'patrimonio' => $contributions + $retained - $paidDividends,
                'pasivo_patrimonio' => $debt + $taxPayable + $payable + $shareOwed + $contributions + $retained - $paidDividends,
            ];
        }

        // ---------- Ratios financieros por año (con el balance al cierre y el estado de resultados del año) ----------
        $ratio = fn (float $a, float $b) => abs($b) < 0.005 ? null : $a / $b;
        $ratios = array_map(function (array $row) use ($balance, $ratio) {
            $b = $balance[$row['anio']];

            return [
                'anio' => $row['anio'],
                // Pasivo corriente: la deuda que se paga el año siguiente y el impuesto por pagar
                'liquidez_corriente' => $ratio($b['caja'] + $b['cuentas_por_cobrar'] + $b['inventario'], $b['deuda_corriente'] + $b['impuesto_por_pagar'] + $b['cuentas_por_pagar'] + $b['participacion_por_pagar']),
                'endeudamiento' => $ratio($b['deuda'], $b['activo_total']),
                'deuda_patrimonio' => $b['patrimonio'] > 0 ? $ratio($b['deuda'], $b['patrimonio']) : null,
                'margen_operativo' => $ratio($row['utilidad_operativa'], $row['ventas']),
                'margen_neto' => $ratio($row['utilidad_neta'], $row['ventas']),
                'roa' => $ratio($row['utilidad_neta'], $b['activo_total']),
                'roe' => $b['patrimonio'] > 0 ? $ratio($row['utilidad_neta'], $b['patrimonio']) : null,
            ];
        }, $annual);

        // Caja más baja del año 1, mes a mes (después de la cuota del préstamo y de los pagos a cuenta del impuesto)
        // La más baja entre los meses de operación (el saldo inicial no es un mes de operación)
        $lowestCash = INF;
        $running = $initialCash;
        foreach ($monthlyCash as $row) {
            if ($row['mes'] > 0) {
                $running += $row['financiero'];
                $lowestCash = min($lowestCash, $running);
            }
        }

        // ---------- Alertas: datos que el jurado observaría ----------
        $alerts = [];
        // Solo para el estudiante (no va al texto): sin RUC no hay impuesto a la renta ni IGV
        if ($p['regimen_tributario'] === 'SIN_RUC') {
            $eligible = array_filter($regimes, fn ($x) => $x['califica']);
            $cheapest = $eligible ? min(array_column($eligible, 'impuesto_anio1')) : null;
            $alerts[] = [
                'clave' => 'sin_ruc',
                'solo_modal' => true,
                'mensaje' => 'El cálculo no incluye impuesto a la renta ni IGV, porque no se indicó un régimen tributario (negocio sin RUC).'
                    . ($cheapest !== null ? sprintf(' Con RUC, en el régimen más conveniente pagaría unos S/ %s de impuesto a la renta en el año 1.', number_format($cheapest, 2, '.', ' ')) : '')
                    . ' Si tendrá RUC, elige el régimen tributario.',
            ];
        }
        // Solo para el estudiante: el régimen elegido no admite estas ventas (el impuesto calculado no le correspondería)
        // (en RER y MYPE solo cuenta el año 1: si después superan el tope, el cálculo ya pasa al régimen siguiente)
        $names = ['NRUS' => 'Nuevo RUS', 'RER' => 'RER', 'MYPE' => 'MYPE Tributario', 'GENERAL' => 'Régimen General'];
        $chosenRegime = $regimes[$p['regimen_tributario']] ?? null;
        if ($chosenRegime && in_array($p['regimen_tributario'], ['RER', 'MYPE'], true)) {
            $firstYearReason = FinancialFormulas::regimeIneligibility($p['regimen_tributario'], $annual[0]['ventas'], max($monthlySalesOf($annual[0]) ?: [0.0]), $p['uit']);
            $chosenRegime = ['califica' => $firstYearReason === null, 'motivo' => $firstYearReason];
        }
        foreach ($regimeChanges as $change) {
            $alerts[] = [
                'clave' => 'cambio_regimen',
                'solo_modal' => true,
                'mensaje' => sprintf('Desde el año %d las ventas superan el tope del %s: el cálculo pasa al %s desde ese año.', $change['anio'], $names[$change['de']], $names[$change['a']]),
            ];
        }
        if ($chosenRegime && !$chosenRegime['califica']) {
            $eligible = array_filter($regimes, fn ($x) => $x['califica']);
            $best = $eligible ? array_search(min(array_column($eligible, 'impuesto_total')), array_map(fn ($x) => $x['impuesto_total'], $eligible)) : null;
            $alerts[] = [
                'clave' => 'regimen_no_califica',
                'solo_modal' => true,
                'mensaje' => 'Con estas ventas no califica para el ' . $names[$p['regimen_tributario']] . ': ' . $chosenRegime['motivo'] . '.'
                    . ($best !== null ? ' Le correspondería el ' . $names[$best] . '.' : ''),
            ];
        }
        // Solo para el estudiante: un sueldo en planilla menor que la remuneración mínima
        if ($belowMinimum) {
            $alerts[] = [
                'clave' => 'sueldo_bajo_minimo',
                'solo_modal' => true,
                'mensaje' => 'En planilla, el sueldo no puede ser menor que la remuneración mínima (S/ ' . number_format($p['rmv'], 2, '.', ' ') . ' por 8 horas al día): ' . implode('; ', $belowMinimum) . '. Corrige el sueldo o las horas, o elige «Sin planilla».',
            ];
        }
        // Solo para el estudiante (no va al texto): sin planilla no hay EsSalud ni beneficios
        if ($p['regimen_laboral'] === 'SIN_PLANILLA' && $payroll) {
            $wages = array_sum(array_column($payroll, 'sueldos'));
            $alerts[] = [
                'clave' => 'sin_planilla',
                'solo_modal' => true,
                'mensaje' => sprintf(
                    'El pago al personal no incluye EsSalud ni beneficios, porque no se indicó que los trabajadores estarán en planilla. En planilla como microempresa, el costo subiría S/ %s al año (EsSalud %s %%). Si estarán en planilla, elige el régimen laboral.',
                    number_format(FinancialFormulas::law('essalud') * $wages, 2, '.', ' '),
                    rtrim(rtrim(number_format(FinancialFormulas::law('essalud') * 100, 2, '.', ''), '0'), '.')
                ),
            ];
        }
        if ($initialCash < 0) {
            $alerts[] = [
                'clave' => 'financiamiento_insuficiente',
                'mensaje' => sprintf(
                    'El aporte y el préstamo (S/ %s) no alcanzan para los activos, los gastos preoperativos y las garantías (S/ %s): faltan S/ %s antes de empezar a vender.',
                    number_format($contributions + $loanTotal, 2, '.', ' '),
                    number_format($assetsTotal + $preoperative + $guarantees, 2, '.', ' '),
                    number_format(-$initialCash, 2, '.', ' ')
                ),
            ];
        } elseif ($lowestCash < 0) {
            $alerts[] = [
                'clave' => 'caja_negativa',
                'mensaje' => sprintf(
                    'En algún mes del año 1 la caja queda en negativo (S/ %s en su punto más bajo): el capital de trabajo no alcanza para cubrir los meses de menos ventas.',
                    number_format($lowestCash, 2, '.', ' ')
                ),
            ];
        }
        if ($contributions > 0 && $loanTotal > $contributions) {
            $alerts[] = [
                'clave' => 'endeudamiento_alto',
                'mensaje' => sprintf(
                    'Al inicio, la deuda (S/ %s) es %s veces el aporte propio (S/ %s): el negocio depende sobre todo del préstamo.',
                    number_format($loanTotal, 2, '.', ' '),
                    number_format($loanTotal / $contributions, 2, '.', ' '),
                    number_format($contributions, 2, '.', ' ')
                ),
            ];
        }
        if ($p['costo_capital_propio'] !== null && $loanTotal > 0 && $p['costo_capital_propio'] < $costOfDebt) {
            $alerts[] = [
                'clave' => 'capital_propio_menor_que_deuda',
                'mensaje' => sprintf(
                    'El costo del capital propio (%s %%) es menor que el costo de la deuda (%s %%). Suele ser mayor, porque el socio asume más riesgo que el banco: revisa cómo lo estimaste.',
                    round($p['costo_capital_propio'] * 100, 2),
                    round($costOfDebt * 100, 2)
                ),
            ];
        }

        $result = [
            'completo' => true,
            'faltantes' => [],
            'productos' => $products,
            'costos_fijos_mensuales' => [
                'otros' => $otherFixed,
                'planilla' => $payrollAnnual / 12,
                'total' => $fixedMonthly,
            ],
            'planilla' => $payroll,
            // Puestos que se contratan después del año 1, con su costo anual a precios del año 1
            'planilla_posterior' => $laterPayroll,
            'punto_equilibrio' => [
                'existe' => $breakEven['existe'],
                'unidades' => $breakEven['unidades'],
                // No se vende una fracción de unidad: se redondea hacia arriba
                'unidades_redondeadas' => $breakEvenRounded,
                'por_producto' => $breakEven['por_producto'],
                'margen_ponderado' => $breakEven['margen_ponderado'],
                'meta_mensual_promedio' => $averageMonthlyUnits,
                'cubre_costos' => $breakEven['existe'] && $averageMonthlyUnits >= $breakEven['unidades'],
                'costos' => $breakEvenCosts,
                // Ventas en soles de las unidades redondeadas, al precio promedio ponderado
                'ventas' => $breakEven['existe'] ? $breakEvenRounded * $averagePrice : null,
                // De caja: sin depreciación ni amortización (unidades, redondeadas hacia arriba, y ventas en soles)
                'caja' => $cashBreakEven === null ? null : [
                    'costos' => $cashCosts,
                    // Parte de la cuota que devuelve el capital de los préstamos (promedio mensual del año 1)
                    'capital_prestamos' => $principalMonthly,
                    'unidades' => $cashBreakEven,
                    'unidades_redondeadas' => (int) ceil($cashBreakEven - 1e-9),
                    'ventas' => (int) ceil($cashBreakEven - 1e-9) * $averagePrice,
                ],
                // Meses del año 1 que venden menos que el punto de equilibrio (por temporada)
                'meses_bajo_equilibrio' => $breakEven['existe']
                    ? array_values(array_column(array_filter($monthly, fn ($row) => $row['unidades'] < $breakEvenRounded), 'mes'))
                    : [],
            ],
            'regimenes' => $regimes,
            // Cambios de régimen por el crecimiento de las ventas: [{anio, de, a}]
            'cambios_regimen' => $regimeChanges,
            'capacidad' => $capacityCheck,
            // Supuestos que el texto debe declarar
            'supuestos' => [
                'inflacion_costos' => $p['inflacion_costos'],
                'ventas_afectas_igv' => $p['ventas_afectas_igv'],
                // Ventas no afectas porque el negocio está en una zona exonerada de la Amazonía (Ley 27037)
                'zona_exonerada_igv' => $p['zona_exonerada_igv'] ?? false,
                'regimen_laboral' => $p['regimen_laboral'],
                'aumento_precio' => $p['aumento_precio'],
                // Datos que no se indicaron y se tomaron por defecto, con el valor usado (en las unidades del modal)
                'por_defecto' => $p['por_defecto'],
                // Parámetros con los que se calculó (los indicados y los tomados por defecto)
                'parametros' => array_intersect_key($p, array_flip(['regimen_tributario', 'ventas_afectas_igv', 'precio_incluye_igv', 'tipo_tasa', 'costo_capital_propio', 'tasa_descuento', 'horizonte_anios', 'regimen_laboral', 'aumento_precio', 'ventas_almacenables', 'detraccion_tasa', 'ventas_detraccion', 'ventas_dolares', 'compras_dolares', 'variacion_tipo_cambio', 'ventas_exportacion', 'participacion_trabajadores', 'actividad', 'tipo_empresa', 'reparto_utilidades'])),
                // Activos sin vida útil indicada: la de su tipo de bien (tabla de SUNAT), con los años usados
                'vidas_propuestas' => array_values(array_map(fn ($asset) => ['concepto' => (string) $asset['concepto'], 'anios' => (float) $asset['vida_util']], array_filter($input['activos'] ?? [], fn ($asset) => !empty($asset['vida_util_propuesta'])))),
                'plazos_propuestos' => array_values(array_map(fn ($loan) => $loan['concepto'], array_filter($input['prestamos'] ?? [], fn ($loan) => !empty($loan['plazo_propuesto'])))),
                'merma' => $p['merma'],
                // Parte del ingreso del año 1 que es al crédito y, si el crédito es solo de algunos productos, cuáles
                'ventas_credito' => array_sum($salesByMonth) > 0
                    ? array_sum(array_map(fn ($s, $c) => $s * $c, $salesByMonth, $creditByMonth)) / array_sum($salesByMonth)
                    : $p['ventas_credito'],
                'productos_credito' => array_values(array_map(fn ($product) => ['concepto' => $product['concepto'], 'parte' => $product['ventas_credito']],
                    array_filter($products, fn ($product) => $product['ventas_credito'] > 0 && $product['ventas_credito'] !== $p['ventas_credito']))),
                'compras_credito' => $p['compras_credito'],
                'dias_pago' => $p['dias_pago'],
                'dias_cobro' => $p['dias_cobro'],
                'descuento_promociones' => $discount,
                'promociones' => array_map(fn ($x) => ['concepto' => (string) $x['concepto'], 'descuento' => (float) $x['descuento'], 'participacion' => (float) ($x['participacion'] ?? 1), 'gratis_cada' => $x['gratis_cada'] ?? null], $promotions),
                'comisiones' => array_map(fn ($c) => ['concepto' => (string) $c['concepto'], 'tasa' => (float) $c['tasa'], 'participacion' => (float) ($c['participacion'] ?? 1)], $commissions),
                // Compras sin indicación de IGV: qué se supuso por su concepto
                'igv_compras' => array_map(fn ($concepts) => array_keys($concepts), $igvAssumed),
            ],
            'inversion' => [
                // Cada activo con el año en que se compra y su valor en libros al final (de su última compra)
                'activos' => array_map(fn ($asset, $i) => $asset + ['valor_residual' => isset($latestUnits[$i]) ? $bookValue($latestUnits[$i], $years) : 0.0], $assets, array_keys($assets)),
                'activos_total' => $assetsTotal,
                'preoperativos' => $preoperative,
                'garantias' => $guarantees,
                'capital_trabajo' => $workingCapital,
                // IGV de los activos y los preoperativos: se recupera como crédito fiscal
                'igv' => $investmentIgv,
                // Compras de reposición por año (con IGV): un activo que dura menos que el horizonte se vuelve a comprar
                'reposiciones' => array_values(array_map(fn ($unit) => [
                    'anio' => $unit['comprado'],
                    'concepto' => $unit['concepto'],
                    'costo' => $unit['costo'] + $unit['igv'],
                    // Compra nueva (ampliación) o reposición de un activo que terminó su vida útil
                    'nueva' => $unit['nueva'],
                ], array_filter($units, fn ($unit) => $unit['comprado'] > 0))),
                'inventario' => $inventory,
                // El que piden los meses indicados; si el financiamiento no alcanza, es mayor que el capital de trabajo
                'capital_trabajo_requerido' => $requiredWorkingCapital,
                // Los dos métodos: meses de costos y déficit acumulado máximo del año 1 (y el mes en que ocurre)
                'capital_trabajo_metodos' => [
                    'meses' => $monthsWorkingCapital,
                    'deficit' => $deficitWorkingCapital,
                    'mes_deficit' => $deficitMonth,
                    'usado' => $deficitWorkingCapital > $monthsWorkingCapital + 0.005 ? 'deficit' : 'meses',
                ],
                'total' => $investment,
            ],
            'alertas' => $alerts,
            'financiamiento' => [
                'aportes' => $contributions,
                // El aporte en bienes (activos que entrega un socio) y el aporte en dinero
                'aportes_bienes' => $inKindContributions,
                'aportes_dinero' => $cashContributions,
                'prestamos_posteriores' => array_sum($laterLoansAt),
                'prestamos' => $loans,
                'prestamos_total' => $loanTotal,
            ],
            'estado_resultados_mensual' => $monthly,
            'estado_resultados' => $annual,
            'valor_residual' => $residual,
            'flujo_economico' => $economic,
            'flujo_financiero' => $financial,
            'flujo_mensual_anio1' => $monthlyCash,
            'rentabilidad' => [
                ...$this->bothFlows($p, $contributions, $loanTotal, $costOfDebt, $shieldRate, $economic, $financial,
                    array_column($annual, 'ventas'), $recovery + $receivableRecovery),
                'tasa' => $rate,
                'wacc' => $wacc,
                // Costo del capital propio calculado con el CAPM (null si el estudiante lo indicó directamente)
                'capm' => $p['capm'],
                'flujo_usado' => $useEconomic ? 'economico' : 'financiero',
                'van' => FinancialFormulas::npv($rate, $flows),
                'tir' => FinancialFormulas::irr($flows),
                'recuperacion_simple' => ($simplePayback = $payback(null))['valor'],
                'recuperacion_descontada' => ($discountedPayback = $payback($rate))['valor'],
                'recuperacion_simple_base' => $simplePayback['base'],
                'recuperacion_descontada_base' => $discountedPayback['base'],
            ],
            'balance' => $balance,
            // Reserva legal y dividendos por año (vacío si no aplica)
            'dividendos' => $dividends,
            'ratios' => $ratios,
            'caja_minima_anio1' => $lowestCash,
        ];

        foreach ($capacityCheck['anios_excedidos'] ?? [] as $over) {
            $result['alertas'][] = [
                'clave' => 'ventas_sobre_capacidad',
                'mensaje' => sprintf(
                    'Desde el año %d la demanda supera la capacidad del negocio (%s unidades al mes%s): las ventas se limitan a la capacidad y en el horizonte se dejan de atender %s unidades (%s en el año %d). Para atenderlas habría que ampliar la capacidad (más personal, más horas de atención o más equipos) y registrar ese costo y la nueva capacidad.',
                    $over['anio'],
                    number_format($capacityCheck['mensual'], 0, '.', ' '),
                    $capacityCheck['almacenable'] ? ', ' . number_format($capacityCheck['mensual'] * 12, 0, '.', ' ') . ' al año' : '',
                    number_format($capacityCheck['no_atendidas_total'], 0, '.', ' '),
                    number_format($over['no_atendidas'], 0, '.', ' '),
                    $over['anio']
                ),
            ];
            break;
        }

        // ---------- Escenarios: el mismo cálculo con las ventas y el costo variable modificados ----------
        if (!isset($input['ajuste'])) {
            $result['sensibilidad'] = $this->sensitivity($input, $result['rentabilidad']['van']);
            $result['escenarios'] = $this->scenarios($input, $result);
            if (($result['escenarios']['pesimista']['van'] ?? 0) < 0 && $result['rentabilidad']['van'] >= 0) {
                $result['alertas'][] = [
                    'clave' => 'escenario_pesimista_negativo',
                    'mensaje' => sprintf(
                        'En el escenario pesimista el VAN es negativo (S/ %s): si las ventas o los costos se alejan de lo previsto, el proyecto deja de ser rentable.',
                        number_format($result['escenarios']['pesimista']['van'], 2, '.', ' ')
                    ),
                ];
            }
        }

        return $result;
    }

    // Supuestos que se usan si el estudiante no los indica (variación sobre el escenario probable)
    public const ESCENARIOS_POR_DEFECTO = [
        'pesimista' => ['ventas' => -0.20, 'costo_variable' => 0.10],
        'optimista' => ['ventas' => 0.20, 'costo_variable' => -0.05],
    ];

    /**
     * Pesimista, probable y optimista. El probable es el cálculo con los datos registrados; los otros cambian
     * las unidades vendidas y el costo variable por unidad en el porcentaje indicado (o el de ESCENARIOS_POR_DEFECTO).
     */
    private function scenarios(array $input, array $base): array
    {
        $summary = fn (array $r, array $assumptions, bool $byDefault) => [
            'ventas_pct' => $assumptions['ventas'],
            'costo_variable_pct' => $assumptions['costo_variable'],
            'por_defecto' => $byDefault,
            'unidades_anio1' => array_sum(array_column($r['productos'], 'unidades_anio1')),
            'ventas_anio1' => $r['estado_resultados'][0]['ventas'],
            'utilidad_neta_anio1' => $r['estado_resultados'][0]['utilidad_neta'],
            'punto_equilibrio' => $r['punto_equilibrio']['unidades_redondeadas'],
            'van' => $r['rentabilidad']['van'],
            'tir' => $r['rentabilidad']['tir'],
            'recuperacion_descontada' => $r['rentabilidad']['recuperacion_descontada'],
            // Unidades que no se atienden por falta de capacidad en el horizonte
            'no_atendidas' => $r['capacidad']['no_atendidas_total'] ?? 0.0,
        ];

        $given = $input['escenarios'] ?? [];
        $result = [];
        foreach (['pesimista', 'probable', 'optimista'] as $name) {
            if ($name === 'probable') {
                $result[$name] = $summary($base, ['ventas' => 0.0, 'costo_variable' => 0.0], false);
                continue;
            }

            $byDefault = !isset($given[$name]['ventas']) && !isset($given[$name]['costo_variable']);
            $assumptions = [
                'ventas' => (float) ($given[$name]['ventas'] ?? ($byDefault ? self::ESCENARIOS_POR_DEFECTO[$name]['ventas'] : 0)),
                'costo_variable' => (float) ($given[$name]['costo_variable'] ?? ($byDefault ? self::ESCENARIOS_POR_DEFECTO[$name]['costo_variable'] : 0)),
            ];
            $r = $this->compute([...$input, 'ajuste' => $assumptions]);
            $result[$name] = $r['completo'] ? $summary($r, $assumptions, $byDefault) : null;
        }

        return $result;
    }

    public const SENSIBILIDAD_VARIACIONES = [-0.20, -0.10, 0.10, 0.20];

    /**
     * Análisis de sensibilidad: el VAN cuando cambia una sola variable (las demás quedan igual) y el cambio de esa
     * variable que lleva el VAN a cero (valor crítico; null si no llega a cero en el rango buscado).
     * Precio y ventas, hacia abajo; costo de los insumos y costos fijos, hacia arriba (con VAN negativo, al revés).
     */
    private function sensitivity(array $input, float $baseNpv): array
    {
        $variables = [
            'precio' => ['nombre' => 'Precio de venta', 'baja' => true, 'input' => function (array $in, float $f) {
                $in['productos'] = array_map(fn ($x) => [...$x, 'precio' => (float) $x['precio'] * (1 + $f)], $in['productos']);

                return [...$in, 'ajuste' => ['ventas' => 0.0]];
            }],
            'ventas' => ['nombre' => 'Unidades vendidas', 'baja' => true, 'input' => fn (array $in, float $f) => [...$in, 'ajuste' => ['ventas' => $f]]],
            'costo_variable' => ['nombre' => 'Costo de los insumos por unidad', 'baja' => false, 'input' => fn (array $in, float $f) => [...$in, 'ajuste' => ['costo_variable' => $f]]],
            'costos_fijos' => ['nombre' => 'Costos fijos (con la planilla)', 'baja' => false, 'input' => function (array $in, float $f) {
                $in['costos_fijos'] = array_map(fn ($x) => [...$x, 'valor' => (float) $x['valor'] * (1 + $f)], $in['costos_fijos'] ?? []);
                $in['puestos'] = array_map(fn ($x) => [...$x, 'sueldo' => (float) $x['sueldo'] * (1 + $f)], $in['puestos'] ?? []);

                return [...$in, 'ajuste' => ['ventas' => 0.0]];
            }],
        ];

        $result = [];
        foreach ($variables as $key => $variable) {
            $npv = function (float $f) use ($input, $variable): ?float {
                $r = $this->compute(($variable['input'])($input, $f));

                return $r['completo'] ? $r['rentabilidad']['van'] : null;
            };
            $values = array_map($npv, self::SENSIBILIDAD_VARIACIONES);

            // Valor crítico por bisección: hacia donde el VAN se acerca a cero
            $down = $variable['baja'] === ($baseNpv >= 0);
            $limit = $down ? -0.99 : 5.0;
            $critical = null;
            $atLimit = $npv($limit);
            // Hacia arriba no hay un tope natural: si con +500 % el VAN aún no llega a cero, se amplía (hasta +10 000 %)
            while (!$down && $atLimit !== null && ($atLimit <= 0) !== ($baseNpv >= 0) && $limit < 100.0) {
                $limit *= 2;
                $atLimit = $npv($limit);
            }
            if ($atLimit !== null && ($atLimit <= 0) === ($baseNpv >= 0)) {
                [$low, $high] = [0.0, $limit];
                for ($i = 0; $i < 40 && abs($high - $low) > 1e-5; $i++) {
                    $mid = ($low + $high) / 2;
                    $value = $npv($mid);
                    if ($value === null) {
                        break;
                    }
                    if (($value <= 0) === ($baseNpv >= 0)) {
                        $high = $mid;
                    } else {
                        $low = $mid;
                    }
                }
                $critical = ($low + $high) / 2;
            }

            $result[$key] = ['nombre' => $variable['nombre'], 'van' => $values, 'critico' => $critical];
        }

        // Variable crítica: la que lleva el VAN a cero con el menor cambio
        $withCritical = array_filter($result, fn ($x) => $x['critico'] !== null);
        uasort($withCritical, fn ($a, $b) => abs($a['critico']) <=> abs($b['critico']));

        return [
            'variaciones' => self::SENSIBILIDAD_VARIACIONES,
            'van_base' => $baseNpv,
            'variables' => $result,
            'variable_critica' => array_key_first($withCritical),
        ];
    }

    // Costo variable por unidad: directo, por insumos (precio × cantidad) o por costos mensuales ÷ unidades;
    // $value(monto, fila) da la parte que se usa (costo o crédito fiscal)
    private function unitVariableCost(array $product, callable $value): float
    {
        if (isset($product['cvu'])) {
            return $value((float) $product['cvu'], $product);
        }

        if (!empty($product['insumos'])) {
            return array_sum(array_map(fn ($input) => $value((float) $input['valor'] * (float) ($input['cantidad'] ?? 1), $input), $product['insumos']));
        }

        if (!empty($product['costos_variables_mensuales']) && (float) ($product['unidades_referencia'] ?? 0) > 0) {
            return array_sum(array_map(fn ($cost) => $value((float) $cost['valor'], $cost), $product['costos_variables_mensuales']))
                / (float) $product['unidades_referencia'];
        }

        return 0.0;
    }

    /**
     * Estado de resultados por función. Costo de ventas: insumos y mano de obra directa; gastos de ventas: comisiones
     * y costos fijos de ventas; gastos administrativos: lo demás. Suman lo mismo que costo variable + costos fijos
     */
    private function byFunction(float $sales, float $inputs, float $commissions, array $monthlyByFunction, float $factor): array
    {
        $cost = $inputs + $monthlyByFunction['produccion'] * $factor;

        return [
            'mano_obra_directa' => $monthlyByFunction['produccion'] * $factor,
            'costo_ventas' => $cost,
            'utilidad_bruta' => $sales - $cost,
            'gastos_administrativos' => $monthlyByFunction['administrativo'] * $factor,
            'gastos_ventas' => $commissions + $monthlyByFunction['ventas'] * $factor,
        ];
    }

    /**
     * VAN y TIR económicos (flujo sin préstamo, descontado con el WACC; sin préstamo, el WACC es el COK) y financieros
     * (flujo con préstamo, descontado con el COK), y relación beneficio/costo del flujo económico: valor actual de los
     * ingresos (ventas y recuperación final) ÷ valor actual de los egresos (inversión y lo demás que sale)
     */
    private function bothFlows(array $p, float $equity, float $debt, float $costOfDebt, float $shieldRate, array $economic, array $financial, array $sales, float $finalRecovery): array
    {
        $cok = $p['costo_capital_propio'] ?? $p['tasa_descuento'];
        $economicRate = $p['costo_capital_propio'] !== null
            ? FinancialFormulas::wacc($equity, $debt, $p['costo_capital_propio'], $costOfDebt, $shieldRate)
            : $p['tasa_descuento'];

        $benefits = [0.0];
        foreach ($sales as $i => $amount) {
            $benefits[] = $amount + ($i === count($sales) - 1 ? $finalRecovery : 0.0);
        }
        $costs = array_map(fn ($benefit, $flow) => $benefit - $flow, $benefits, $economic);
        $presentCosts = FinancialFormulas::npv($economicRate, $costs);

        return [
            'economico' => ['tasa' => $economicRate, 'van' => FinancialFormulas::npv($economicRate, $economic), 'tir' => FinancialFormulas::irr($economic)],
            'financiero' => ['tasa' => $cok, 'van' => FinancialFormulas::npv($cok, $financial), 'tir' => FinancialFormulas::irr($financial)],
            'beneficio_costo' => [
                'valor' => $presentCosts > 0 ? FinancialFormulas::npv($economicRate, $benefits) / $presentCosts : null,
                'ingresos' => FinancialFormulas::npv($economicRate, $benefits),
                'egresos' => $presentCosts,
                'tasa' => $economicRate,
            ],
        ];
    }

    private function growthOfYear(float|array $growth, int $year): float
    {
        if (is_array($growth)) {
            // Lista desde el año 2: el primer elemento es el crecimiento del año 2
            return (float) ($growth[$year - 2] ?? end($growth) ?: 0.0);
        }

        return $growth;
    }

    private function parameters(array $params, array $input = []): array
    {
        // Lo que no se indicó se toma por defecto (se guarda en 'por_defecto' para declararlo y poder cambiarlo)
        $defaults = [];
        $given = fn (string $key) => array_key_exists($key, $params) && $params[$key] !== null && $params[$key] !== '';

        // Sin régimen tributario: negocio sin RUC (no paga impuesto a la renta ni IGV)
        $regime = $given('regimen_tributario') ? strtoupper((string) $params['regimen_tributario']) : 'SIN_RUC';
        if (!$given('regimen_tributario')) {
            $defaults['regimen_tributario'] = 'SIN_RUC';
        }
        // En el Nuevo RUS la cuota mensual ya incluye el IGV, y sin RUC no se cobra: las ventas no se tratan como afectas
        $canBeAffected = !in_array($regime, ['NRUS', 'SIN_RUC'], true);
        // En una zona exonerada de la Amazonía (Ley 27037) se propone que las ventas no están afectas
        $exemptZone = !empty($params['zona_exonerada_igv']);
        if ($canBeAffected && !$given('ventas_afectas_igv')) {
            $defaults['ventas_afectas_igv'] = $exemptZone ? 0 : 1;
        }
        $affected = $canBeAffected && (bool) ($params['ventas_afectas_igv'] ?? !$exemptZone);
        // El precio al consumidor final se publica con el IGV incluido
        if ($affected && !$given('precio_incluye_igv')) {
            $defaults['precio_incluye_igv'] = 1;
        }

        $loanRates = array_map(fn ($loan) => (float) ($loan['tea'] ?? 0), array_filter($input['prestamos'] ?? [], fn ($loan) => (float) ($loan['monto'] ?? 0) > 0));
        $rateType = $given('tipo_tasa') ? strtoupper((string) $params['tipo_tasa']) : ($loanRates ? 'WACC' : 'COK');
        if (!$given('tipo_tasa')) {
            $defaults['tipo_tasa'] = $rateType;
        }
        // Sin costo del capital propio ni tasa: una rentabilidad mínima de referencia, no menor que la tasa del préstamo
        $equityCost = $given('costo_capital_propio') ? (float) $params['costo_capital_propio'] : null;
        $discountRate = $given('tasa_descuento') ? (float) $params['tasa_descuento'] : null;
        // CAPM (si el estudiante dio la tasa libre de riesgo, la beta y la prima de mercado; el riesgo país es opcional):
        // la beta del sector se apalanca con la deuda y el aporte del plan, y da el costo del capital propio
        $capm = null;
        $c = (array) ($params['capm'] ?? []);
        if ($equityCost === null && isset($c['tasa_libre'], $c['beta'], $c['prima_mercado'])) {
            // Misma base que el WACC: todos los aportes (dinero y bienes) y solo los préstamos que se reciben al empezar
            $equity = array_sum(array_map(fn ($item) => (float) ($item['valor'] ?? 0), $input['aportes'] ?? []))
                + array_sum(array_map(fn ($asset) => (float) ($asset['valor'] ?? 0) * (float) ($asset['cantidad'] ?? 1),
                    array_filter($input['activos'] ?? [], fn ($asset) => !empty($asset['aporte']) && (int) ($asset['anio_compra'] ?? 1) <= 1)));
            $debt = array_sum(array_map(fn ($loan) => (float) ($loan['monto'] ?? 0),
                array_filter($input['prestamos'] ?? [], fn ($loan) => max(1, (int) ($loan['anio'] ?? 1)) === 1)));
            FinancialFormulas::useLaw($this->law($params));
            $tax = FinancialFormulas::shieldTaxRate($regime);
            $leveredBeta = $equity > 0 ? (float) $c['beta'] * (1 + (1 - $tax) * $debt / $equity) : (float) $c['beta'];
            $equityCost = (float) $c['tasa_libre'] + $leveredBeta * (float) $c['prima_mercado'] + (float) ($c['riesgo_pais'] ?? 0);
            $capm = [
                'tasa_libre' => (float) $c['tasa_libre'],
                'beta_desapalancada' => (float) $c['beta'],
                'deuda' => $debt,
                'aporte' => $equity,
                'impuesto' => $tax,
                'beta_apalancada' => $leveredBeta,
                'prima_mercado' => (float) $c['prima_mercado'],
                'riesgo_pais' => (float) ($c['riesgo_pais'] ?? 0),
                'costo' => $equityCost,
            ];
        }
        if ($equityCost === null && $discountRate === null) {
            $equityCost = max(self::DEFAULT_COK, $loanRates ? max($loanRates) : 0.0);
            $defaults['costo_capital_propio'] = round($equityCost * 100, 2);
        }

        // Participación de los trabajadores: si tendrá más de 20 en planilla y no se indicó, el 5 % (otras actividades;
        // industria, pesca y telecomunicaciones 10 %, comercio y restaurantes 8 %, minería 8 %)
        $staff = array_sum(array_map(fn ($x) => (float) ($x['cantidad'] ?? 1), $input['puestos'] ?? []));
        $activity = strtoupper((string) ($params['actividad'] ?? ''));
        $activityRate = match ($activity) {
            'INDUSTRIA', 'PESCA', 'TELECOMUNICACIONES' => 0.10,
            'COMERCIO', 'RESTAURANTE', 'MINERIA' => 0.08,
            default => 0.05,
        };
        $profitShare = $given('participacion_trabajadores') ? (float) $params['participacion_trabajadores'] : $activityRate;
        if (!$given('participacion_trabajadores') && $activity === '' && $staff > 20 && strtoupper((string) ($params['regimen_laboral'] ?? '')) !== 'SIN_PLANILLA') {
            $defaults['participacion_trabajadores'] = 5;
        }

        $horizon = (int) ($params['horizonte_anios'] ?? 0);
        if ($horizon < 1) {
            $horizon = self::DEFAULT_HORIZONTE;
            $defaults['horizonte_anios'] = $horizon;
        }
        // Con capacidad y sin decir si lo que se vende se puede almacenar: tope mensual (servicios y perecibles)
        if (!$given('ventas_almacenables') && (float) ($input['capacidad_mensual'] ?? 0) > 0) {
            $defaults['ventas_almacenables'] = 0;
        }

        return [
            'ventas_afectas_igv' => $affected,
            'zona_exonerada_igv' => $exemptZone && !$given('ventas_afectas_igv'),
            'precio_incluye_igv' => $affected && (bool) ($params['precio_incluye_igv'] ?? true),
            'regimen_tributario' => $regime,
            // Si no se dice que el personal estará en planilla, se paga solo lo acordado
            'regimen_laboral' => strtoupper((string) ($params['regimen_laboral'] ?? '') ?: 'SIN_PLANILLA'),
            'tipo_tasa' => $rateType,
            'costo_capital_propio' => $equityCost,
            'capm' => $capm,
            'tasa_descuento' => $discountRate,
            'horizonte_anios' => $horizon,
            'por_defecto' => $defaults,
            'aumento_precio' => is_array($params['aumento_precio'] ?? null)
                ? array_map('floatval', $params['aumento_precio'])
                : (float) ($params['aumento_precio'] ?? 0),
            'meses_capital_trabajo' => (float) ($params['meses_capital_trabajo'] ?? 0),
            // Merma de insumos (0 a 0.9), parte de las ventas al crédito (0 a 1) y días que se tarda en cobrarlas
            'merma' => max(0.0, min(0.9, (float) ($params['merma'] ?? 0))),
            'ventas_credito' => max(0.0, min(1.0, (float) ($params['ventas_credito'] ?? 0))),
            // Detracción: tasa (0.12 = 12 %) y parte de las ventas sujeta (toda, si se dio la tasa y no la parte)
            'detraccion_tasa' => max(0.0, min(1.0, (float) ($params['detraccion_tasa'] ?? 0))),
            'ventas_detraccion' => max(0.0, min(1.0, (float) ($params['ventas_detraccion'] ?? 1))),
            // Tipo de cambio: parte de las ventas y de los insumos en dólares, y variación anual esperada
            'ventas_dolares' => max(0.0, min(1.0, (float) ($params['ventas_dolares'] ?? 0))),
            'compras_dolares' => max(0.0, min(1.0, (float) ($params['compras_dolares'] ?? 0))),
            'variacion_tipo_cambio' => (float) ($params['variacion_tipo_cambio'] ?? 0),
            // Parte de las ventas que se exporta (sin IGV; el IGV de las compras se devuelve)
            'ventas_exportacion' => max(0.0, min(1.0, (float) ($params['ventas_exportacion'] ?? 0))),
            'participacion_trabajadores' => $profitShare,
            'actividad' => $activity ?: null,
            // Forma legal (PERSONA_NATURAL, EIRL, SRL, SAC, SA) y parte de la utilidad que se reparte a los socios
            'tipo_empresa' => strtoupper((string) ($params['tipo_empresa'] ?? '')) ?: 'PERSONA_NATURAL',
            'reparto_utilidades' => max(0.0, min(1.0, (float) ($params['reparto_utilidades'] ?? 0))),
            'compras_credito' => max(0.0, min(1.0, (float) ($params['compras_credito'] ?? 0))),
            'dias_pago' => (float) ($params['dias_pago'] ?? 0) > 0 ? (float) $params['dias_pago'] : ((float) ($params['compras_credito'] ?? 0) > 0 ? 30.0 : 0.0),
            // Remuneración mínima vital (S/ por 8 horas al día), de los valores de ley
            'rmv' => $this->law($params)['rmv'],
            'dias_cobro' => (float) ($params['dias_cobro'] ?? 0) > 0 ? (float) $params['dias_cobro']
                : ((float) ($params['ventas_credito'] ?? 0) > 0 || array_filter($input['productos'] ?? [], fn ($x) => (float) ($x['ventas_credito'] ?? 0) > 0) ? 30.0 : 0.0),
            'crecimiento_ventas' => is_array($params['crecimiento_ventas'] ?? null)
                ? array_map('floatval', $params['crecimiento_ventas'])
                : (float) ($params['crecimiento_ventas'] ?? 0),
            'inflacion_costos' => (float) ($params['inflacion_costos'] ?? 0),
            'recuperar_residual' => (bool) ($params['recuperar_residual'] ?? true),
            // Lo que se vende se puede producir antes y guardar (muebles, ropa): el tope de capacidad es anual.
            // Si no (servicios, perecibles), lo que pasa de la capacidad del mes no se atiende
            'ventas_almacenables' => (bool) ($params['ventas_almacenables'] ?? false),
            'uit' => $this->law($params)['uit'],
            // Valores de ley del plan, en decimales (igv 0.18)
            'ley' => $this->law($params),
        ];
    }

    /**
     * Valores de ley: los indicados en el plan (en las unidades de Datos financieros: igv 18) o los vigentes
     * (FinancialFormulas::LEY), con los porcentajes en decimal. "uit" y "rmv" sueltos se aceptan por compatibilidad.
     */
    private function law(array $params): array
    {
        $given = (array) ($params['ley'] ?? []);
        foreach (['uit', 'rmv'] as $key) {
            if (!isset($given[$key]) && isset($params[$key])) {
                $given[$key] = $params[$key];
            }
        }

        return FinancialFormulas::lawFrom($given);
    }

    // Datos sin los que no se puede calcular (se muestran como "Falta" en la tabla)
    private function missing(array $input): array
    {
        $missing = [];
        $products = $input['productos'] ?? [];

        if (!$products) {
            $missing[] = 'productos';
        }

        foreach ($products as $i => $product) {
            if ((float) ($product['precio'] ?? 0) <= 0) {
                $missing[] = "productos.{$i}.precio";
            }
            if (array_sum(array_map('floatval', $product['ventas'] ?? [])) <= 0) {
                $missing[] = !empty($product['falta_reparto']) ? "productos.{$i}.reparto" : "productos.{$i}.ventas";
            }
            // Sin costo variable el margen sale inflado: no se calcula con 0
            $hasVariableCost = isset($product['cvu'])
                || !empty($product['insumos'])
                || (!empty($product['costos_variables_mensuales']) && (float) ($product['unidades_referencia'] ?? 0) > 0);
            if (!$hasVariableCost) {
                $missing[] = "productos.{$i}.costo_variable";
            }
        }

        // Los parámetros que no se indicaron se toman por defecto (ver parameters)

        foreach ($input['activos'] ?? [] as $i => $asset) {
            if ((float) ($asset['valor'] ?? 0) <= 0) {
                $missing[] = "activos.{$i}.costo";
            }
            if ((float) ($asset['vida_util'] ?? 0) <= 0) {
                $missing[] = "activos.{$i}.vida_util";
            }
        }

        return $missing;
    }
}
