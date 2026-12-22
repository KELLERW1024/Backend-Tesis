<?php

namespace App\Services;

class CalculationService
{
    private const FUNCTIONS = ['suma', 'promedio', 'redondeo', 'min', 'max', 'van', 'tir'];

    // Cifras de uso común que no necesitan origen: días de la semana, meses, horas, días del mes, semanas, total, días del año
    private const COMMON_FIGURES = [7, 12, 24, 30, 52, 100, 365];

    // Números escritos en palabras en los orígenes ("tres conversaciones" → 3)
    private const NUMBER_WORDS = [
        'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7,
        'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13, 'catorce' => 14,
        'quince' => 15, 'dieciséis' => 16, 'diecisiete' => 17, 'dieciocho' => 18, 'diecinueve' => 19, 'veinte' => 20,
        'treinta' => 30, 'cuarenta' => 40, 'cincuenta' => 50, 'sesenta' => 60, 'setenta' => 70, 'ochenta' => 80,
        'noventa' => 90, 'cien' => 100, 'doscientos' => 200, 'trescientos' => 300, 'quinientos' => 500,
        // "la mitad de las utilidades" es el 50 %
        'mitad' => 50,
        // Ordinales: "año 2" se redacta como "segundo año"
        'primer' => 1, 'primero' => 1, 'primera' => 1, 'segundo' => 2, 'segunda' => 2, 'tercer' => 3, 'tercero' => 3,
        'tercera' => 3, 'cuarto' => 4, 'cuarta' => 4, 'quinto' => 5, 'quinta' => 5, 'sexto' => 6, 'sexta' => 6,
        'séptimo' => 7, 'séptima' => 7, 'octavo' => 8, 'octava' => 8, 'noveno' => 9, 'novena' => 9, 'décimo' => 10, 'décima' => 10,
    ];

    private string $expr = '';
    private int $pos = 0;

    // Reemplaza cada {{operación}} por su resultado; si no se puede calcular, queda sin llaves y va a "errors"
    public function resolve(string $text): array
    {
        $calculations = [];
        $errors = [];

        $resolved = preg_replace_callback('/\{\{(.*?)\}\}/su', function ($match) use (&$calculations, &$errors) {
            $expression = trim($match[1]);

            try {
                $result = $this->format($this->evaluate($expression), $this->requestedDecimals($expression));
                $calculations[] = ['expression' => $expression, 'result' => $result];

                return $result;
            } catch (\Throwable $e) {
                $errors[] = $expression;

                return $expression;
            }
        }, $text);

        // La IA a veces escribe la cifra después de la marca ("{{0.25*4 + …}} = 2.85"): queda "2.85 = 2.85"
        foreach ($calculations as $calculation) {
            $value = preg_quote($calculation['result'], '/');
            $resolved = preg_replace('/(?<![\d.,])' . $value . '(\s*%)?\s*=\s*(S\/\s*)?' . $value . '(?![\d.,]*\d)/u', $calculation['result'] . '$1', (string) $resolved) ?? $resolved;
        }

        return ['text' => $resolved ?? $text, 'calculations' => $calculations, 'errors' => $errors];
    }

    // Resuelve las marcas en todos los textos de un arreglo (por ejemplo, la respuesta JSON de la IA)
    public function resolveArray(array $data): array
    {
        $calculations = [];
        $errors = [];

        array_walk_recursive($data, function (&$value) use (&$calculations, &$errors) {
            if (is_string($value) && str_contains($value, '{{')) {
                $result = $this->resolve($value);
                $value = $result['text'];
                $calculations = [...$calculations, ...$result['calculations']];
                $errors = [...$errors, ...$result['errors']];
            }
        });

        return ['data' => $data, 'calculations' => $calculations, 'errors' => $errors];
    }

    public function evaluateFormula(string $formula): ?float
    {
        $formula = str_replace(['{{', '}}'], '', $formula);
        $formula = preg_replace('/\bS\/\.?/iu', '', $formula);
        // Quita las palabras, salvo los nombres de función seguidos de "("
        $formula = preg_replace_callback('/\p{L}[\p{L}_]*/u', function ($match) use ($formula) {
            return in_array(mb_strtolower($match[0]), self::FUNCTIONS, true) ? $match[0] : ' ';
        }, $formula);

        // Solo es fórmula si hay una operación entre cifras o una función ("30%" o "S/ 100" solos no lo son)
        if (!preg_match('/\d\s*%?\s*[-+*\/×÷^]\s*[\d(.]|\)\s*[-+*\/×÷^]|\b(suma|promedio|redondeo|min|max|van|tir)\s*\(/iu', $formula)) {
            return null;
        }

        try {
            return $this->evaluate($formula);
        } catch (\Throwable $e) {
            return null;
        }
    }

    // Operaciones que el estudiante escribió con su resultado ("6 × 22 = 140") y que no cuadran.
    // Solo revisa operaciones explícitas; si no puede calcular una, la deja pasar
    public function checkStatedResults(string $text): array
    {
        $number = '(?:S\/\.?\s*)?(?:\d{1,3}(?:[,\x{00A0}\x{202F} ]\d{3})+|\d+)(?:\.\d+)?(?:\s*%)?';
        $operator = '[-+*\/×÷xX−]';
        $pattern = "/(?<![\d.,])({$number}(?:\s*{$operator}\s*{$number})+)\s*=\s*({$number})(?![\d,.]?\d)/u";

        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER);

        $mistakes = [];

        foreach ($matches as [, $operation, $stated]) {
            $calculated = $this->evaluateFormula($this->plainNumbers($operation));

            if ($calculated === null) {
                continue;
            }

            $statedText = trim(str_replace('%', '', $this->plainNumbers($stated)));
            $statedValue = (float) $statedText;
            $decimals = str_contains($statedText, '.') ? strlen(substr(strrchr($statedText, '.'), 1)) : 0;
            $tolerance = ($decimals === 0 ? 0.5 : 10 ** -$decimals) + 1e-9;
            $isPercent = str_contains($stated, '%');

            // "25 / 100 = 25 %" equivale a 0.25
            $matchesValue = abs($calculated - $statedValue) <= $tolerance
                || ($isPercent && abs($calculated * 100 - $statedValue) <= $tolerance);

            if ($matchesValue) {
                continue;
            }

            $asPercent = $isPercent && preg_match('/[%\/÷]/u', $operation);
            $correct = $asPercent
                ? $this->format($calculated * 100, $decimals ?: null) . ' %'
                : $this->format($calculated, $decimals ?: null);

            $mistakes[] = ['operation' => trim($operation), 'stated' => trim($stated), 'correct' => $correct];
        }

        return $mistakes;
    }

    // "S/ 1,584.50 x 2" → "1584.50 * 2": sin moneda ni separador de miles, con "x" como multiplicación
    private function plainNumbers(string $text): string
    {
        $text = preg_replace('/S\/\.?/iu', '', $text);
        // Separador de miles con coma o con espacio ("1,584", "2 450")
        $text = preg_replace('/(?<=\d)[,\x{00A0}\x{202F} ](?=\d{3}(?!\d))/u', '', $text);

        return preg_replace('/(?<=[\d%\s])[xX](?=[\s\d])/u', '*', $text);
    }

    // Cifras del texto que no aparecen en los orígenes (lo que recibió la IA) ni en sus cálculos: las inventó la IA.
    // No revisa años, numeración, códigos de apartado ni cifras de uso común
    public function untracedFigures(string $text, string $origins, array $calculations = []): array
    {
        $known = $this->figuresIn($this->wordsToDigits($origins));

        foreach ($calculations as $calc) {
            $known = [...$known, ...$this->figuresIn((string) ($calc['result'] ?? ''))];
        }

        $knownValues = [];
        foreach ($known as $figure) {
            $knownValues[] = $figure['value'];

            // 30 % equivale a 0.30, y 0.30 a 30 %
            if ($figure['percent']) {
                $knownValues[] = $figure['value'] / 100;
            } elseif ($figure['value'] > 0 && $figure['value'] < 1) {
                $knownValues[] = $figure['value'] * 100;
            }
        }

        $untraced = [];

        foreach ($this->figuresIn($text, true) as $figure) {
            $traced = false;

            foreach ($knownValues as $value) {
                if (abs($figure['value'] - $value) <= $figure['tolerance']) {
                    $traced = true;
                    break;
                }
            }

            if (!$traced) {
                $untraced[] = $figure['text'];
            }
        }

        return array_values(array_unique($untraced));
    }

    /**
     * ¿La cifra está escrita en el texto? Acepta sus formas habituales: "1 560", "1,560", "S/ 6", "30 %", "40 mil",
     * "tres años", "un mes". Sin tolerancia de redondeo: verifica las cifras que la IA extrae de una respuesta.
     */
    public function appearsIn(float $value, string $text): bool
    {
        // "un mes", "una persona" → 1 (solo antes de una palabra: "un 120" no es "1 120")
        $text = preg_replace('/\bun[oa]?(?=\s+\p{L})/iu', '1', $this->wordsToDigits($text)) ?? $text;

        foreach ($this->figuresIn($text) as $figure) {
            if (abs($figure['value'] - $value) < 0.005) {
                return true;
            }
        }

        return false;
    }

    // Cifras que escribió el tesista y que no aparecen en el texto generado: la IA las omitió
    public function missingFigures(string $studentText, string $generatedText): array
    {
        return $this->untracedFigures($studentText, $generatedText);
    }

    /**
     * El texto sin las oraciones que tienen cifras sin origen. Null si no hay nada que quitar, si quedaría vacío o si
     * así se perdería una cifra que escribió el estudiante.
     */
    public function withoutUntracedSentences(string $text, string $origins, string $studentText, array $calculations = []): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $sentences = preg_split('/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ¿¡«"(])/u', $text) ?: [$text];
        $kept = array_filter($sentences, fn ($sentence) => !$this->untracedFigures($sentence, $origins, $calculations));
        $cleaned = trim(implode(' ', $kept));
        if ($cleaned === '' || count($kept) === count($sentences)
            || (trim($studentText) !== '' && $this->missingFigures($studentText, $cleaned))) {
            return null;
        }

        return $cleaned;
    }

    // Afirmaciones absolutas o exageradas que la redacción suele agregar: [patrón en el texto, raíz que lo justifica si
    // el estudiante la usó]. "Cada vez más grupos" justifica "creciente"; "siempre me piden" no justifica "garantiza"
    private const EXAGERACIONES = [
        ['/\bgarantiz\w*/iu', 'garantiz'],
        ['/\binexisten\w*/iu', 'no hay'],
        ['/\bsin (?:lugar a )?dudas?\b/iu', 'sin duda'],
        ['/\bindudabl\w*/iu', 'sin duda'],
        ['/\bcreciente\w*|\ben auge\b|\bauge\b/iu', 'cada vez mas|crece|creci|aumenta'],
        ['/\bl[ií]der(?:es)?\b/iu', 'lider'],
        ['/\b(?:el|la|los|las) mejor(?:es)?\b/iu', 'mejor'],
        ['/\b[uú]nic[oa]s? (?:en|del|de la)\b/iu', 'unic'],
        ['/\bincomparable\w*/iu', 'incomparable'],
        ['/\b(?:totalmente|absolutamente|completamente)\b/iu', 'totalmente|absolutamente|completamente'],
        ['/\b(?:alta|gran|elevada) demanda\b/iu', 'mucha demanda|alta demanda|gran demanda|muchos clientes|muchas personas'],
        ['/\b[eé]xito (?:asegurado|garantizado)\b/iu', 'exito'],
        // Método de muestreo que el estudiante no declaró: usar la fórmula de la muestra no hace la selección
        // probabilística ni la muestra representativa (una encuesta difundida en redes es por conveniencia)
        ['/\bprobabil[ií]stic\w*/iu', 'probabil|aleator|al azar|sorteo'],
        ['/\brepresentativ\w*/iu', 'representativ'],
        ['/\baleatori\w*|\bal azar\b/iu', 'aleator|al azar|sorteo'],
    ];

    /**
     * Preguntas que escribió el estudiante entre signos (¿…?), tal cual. Solo cuando son dos o más: una sola puede ser
     * parte de su explicación, no un instrumento.
     *
     * @return string[]
     */
    public function studentQuestions(string $text): array
    {
        preg_match_all('/¿[^¿?]{3,250}\?/u', $text, $matches);
        $questions = array_values(array_unique(array_map('trim', $matches[0])));

        return count($questions) >= 2 ? $questions : [];
    }

    // Preguntas del estudiante que la redacción no conserva (se comparan sin tildes, mayúsculas ni signos)
    public function missingQuestions(string $studentText, string $reply): array
    {
        $plain = fn (string $s) => trim(preg_replace('/[^a-z0-9ñ]+/u', ' ', mb_strtolower(\Illuminate\Support\Str::ascii($s))));
        $replyPlain = ' ' . $plain($reply) . ' ';

        return array_values(array_filter($this->studentQuestions($studentText), fn ($q) => !str_contains($replyPlain, ' ' . $plain($q) . ' ')));
    }

    /**
     * Afirmaciones absolutas o exageradas de la redacción que el estudiante no hizo ("inexistencia de una oferta",
     * "garantiza", "creciente tendencia"): se devuelven tal como están escritas en el texto, para corregirlas o quitarlas.
     *
     * @return string[]
     */
    public function exaggerations(string $text, string $studentWritings): array
    {
        $student = mb_strtolower(\Illuminate\Support\Str::ascii($studentWritings));
        $found = [];
        foreach (self::EXAGERACIONES as [$pattern, $roots]) {
            if (!preg_match_all($pattern, $text, $matches)) {
                continue;
            }
            $justified = collect(explode('|', $roots))->contains(fn ($root) => str_contains($student, $root));
            if (!$justified) {
                $found = [...$found, ...$matches[0]];
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * El texto sin las oraciones que contienen alguna de esas cifras (escritas tal cual). Null si no hay nada que
     * quitar, si quedaría vacío o si así se perdería una cifra que escribió el estudiante.
     */
    public function withoutSentencesContaining(string $text, array $figures, string $studentText): ?string
    {
        $text = trim($text);
        if ($text === '' || !$figures) {
            return null;
        }
        $sentences = preg_split('/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ¿¡«"(])/u', $text) ?: [$text];
        $kept = array_filter($sentences, fn ($sentence) => !collect($figures)->contains(fn ($figure) => str_contains($sentence, (string) $figure)));
        $cleaned = trim(implode(' ', $kept));
        if ($cleaned === '' || count($kept) === count($sentences)
            || (trim($studentText) !== '' && $this->missingFigures($studentText, $cleaned))) {
            return null;
        }

        return $cleaned;
    }

    // Oraciones que hablan de lo que el estudiante no dijo ("no se especifica si…", "tampoco se indica…"): en una tesis
    // no van, y no son datos del proyecto
    private const META_FALTANTE = '/\b(no se (especifica|especificó|especificaron|indica|indicó|indicaron|menciona|mencionó|mencionaron|detalla|detalló|detallaron|precisa|precisó|precisaron|aclara|aclaró|aclararon|informa|cuenta con información|contó con información|dispone de información|dispuso de información|ha (especificado|indicado|definido|precisado|detallado|mencionado))|no se han (especificado|indicado|definido|precisado|detallado|mencionado)|tampoco se (especifica|especificó|indica|indicó|menciona|mencionó|detalla|precisa|aclara)|sin (especificar|precisar|indicar|detallar) si|no se (reporta|report[oó]|ha reportado)|no (ha|han) sido (especificad|indicad|definid|precisad|detallad|mencionad|reportad|informad)[oa]s?)\b/iu';

    // Verbo que deja un dato para después ("se definirá", "serán desarrolladas") y la marca de cuándo o dónde
    private const VERBO_POSPUESTO = '/\b(defin|establec|determin|detall|desarroll|analiz|precis|abord|calcul|especific|fij)\w*(rá|rán)\b/iu';

    // Participio ("definida", "desarrolladas"): pospone solo en futuro ("serán desarrolladas") o con "posteriormente";
    // "estipuladas en el plan de operaciones" remite a lo ya dicho
    private const PARTICIPIO_POSPUESTO = '/\b(defin|establec|determin|detall|desarroll|analiz|precis|abord|calcul|especific|fij)\w*[ai]d[oa]s?\b/iu';

    private const FUTURO_O_DESPUES = '/\b(ser[aá]n?|posteriormente|m[aá]s adelante)\b/iu';

    private const MARCA_POSPUESTO = '/\b(posteriormente|m[aá]s adelante|en (el|los|la) (cap[ií]tulos?|apartados?|secci[oó]n|plan de \w+)(?! anterior))/iu';

    /**
     * ¿El texto deja información para después ("el precio se definirá posteriormente", "las oportunidades serán
     * desarrolladas en el capítulo III")? Una respuesta automática así está incompleta: la responde el estudiante.
     */
    public function postponesInformation(string $text): bool
    {
        $sentences = preg_split('/(?<=[.!?])\s+/u', trim($text)) ?: [$text];
        foreach ($sentences as $sentence) {
            $defers = preg_match(self::VERBO_POSPUESTO, $sentence)
                || (preg_match(self::PARTICIPIO_POSPUESTO, $sentence) && preg_match(self::FUTURO_O_DESPUES, $sentence));
            if ($defers && preg_match(self::MARCA_POSPUESTO, $sentence)) {
                return true;
            }
        }

        return false;
    }

    /**
     * El texto sin las oraciones que hablan de información que el estudiante no dio. Null si no hay ninguna o si el
     * texto quedaría vacío.
     */
    public function withoutMissingInfoSentences(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $paragraphs = preg_split('/
\s*
/u', $text) ?: [$text];
        $changed = false;
        $result = [];
        foreach ($paragraphs as $paragraph) {
            $sentences = preg_split('/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ¿¡«"(])/u', trim($paragraph)) ?: [trim($paragraph)];
            $kept = array_filter($sentences, fn ($sentence) => !preg_match(self::META_FALTANTE, $sentence));
            $changed = $changed || count($kept) !== count($sentences);
            if ($kept) {
                $result[] = implode(' ', $kept);
            }
        }
        $cleaned = trim(implode("

", $result));

        return $changed && $cleaned !== '' ? $cleaned : null;
    }

    // Palabras que no dicen de qué es una cifra
    private const PALABRAS_SIN_CONCEPTO = ['para', 'como', 'cada', 'este', 'esta', 'estos', 'estas', 'segun', 'entre', 'desde', 'hasta', 'sobre', 'anual',
        'mensual', 'anos', 'meses', 'periodo', 'periodos', 'durante', 'primer', 'primero', 'segundo', 'tercer', 'cuarto', 'quinto', 'tambien', 'solo', 'mismo',
        'misma', 'mientras', 'porque', 'cuando', 'donde', 'sera', 'seran', 'tiene', 'tienen', 'cual', 'cuales', 'dicho', 'dicha', 'presenta', 'resulta'];

    // Conceptos que se nombran de varias formas: cada palabra se lleva a su forma base
    private const SINONIMOS = ['ingre' => 'venta', 'factu' => 'venta', 'ganan' => 'utili', 'benef' => 'utili', 'gasto' => 'costo', 'egres' => 'costo',
        'desem' => 'inver', 'efect' => 'caja', 'liqui' => 'caja', 'saldo' => 'caja', 'cuota' => 'impue', 'tribu' => 'impue', 'rentab' => 'renta'];

    // Raíz de una palabra para comparar conceptos ("ventas" y "venta" → "venta"; "ingresos" → "venta")
    private function conceptStem(string $word): string
    {
        $stem = mb_substr($word, 0, 5);

        return self::SINONIMOS[$stem] ?? $stem;
    }

    // Palabras de 3 letras que no son siglas con significado (VAN, TIR, IGV, ROE y ROA sí lo son)
    private const PALABRAS_CORTAS = ['los', 'las', 'del', 'que', 'con', 'por', 'una', 'uno', 'ano', 'mes', 'sin', 'son', 'mas', 'muy', 'hay', 'fue', 'era', 'sus', 'les', 'nos', 'esa', 'ese', 'eso', 'cual', 'dia', 'ser', 'sea', 'van'];

    // Raíces de las palabras con significado de un texto
    private function conceptStems(string $text): array
    {
        $plain = mb_strtolower(\Illuminate\Support\Str::ascii($text));
        // "VAN" (en mayúsculas en el texto original) es una sigla; "van" (del verbo ir) no
        preg_match_all('/\b(VAN|TIR|IGV|ROE|ROA|COK|WACC|CTS|UIT)\b/', \Illuminate\Support\Str::ascii($text), $acronyms);
        preg_match_all('/[a-z]{3,}/', $plain, $words);
        $words = array_filter($words[0], fn ($w) => mb_strlen($w) >= 4 || !in_array($w, self::PALABRAS_CORTAS, true));

        return array_values(array_unique([
            ...array_map(fn ($w) => $this->conceptStem($w), array_diff($words, self::PALABRAS_SIN_CONCEPTO)),
            ...array_map(fn ($a) => mb_strtolower($a), $acronyms[1]),
        ]));
    }

    /**
     * Cifras del texto puestas junto a un concepto que no es el suyo: en los RESULTADOS, cada cifra va después de su
     * concepto ("ventas S/ 34 800.00; costo de ventas S/ 4 640.00"), y la oración del texto que la usa debe nombrar ese
     * concepto (o un sinónimo). Evita "el precio se mantiene en S/ 34 800.00" cuando 34 800 son las ventas.
     * Solo se revisan cifras que son datos (con S/, %, decimales o de 100 o más); las que no están en los resultados las
     * revisa untracedFigures.
     *
     * @return array<string, string> cifra del texto => concepto que tiene en los resultados
     */
    public function mislabeledFigures(string $text, string $facts, bool $onlyMoney = false): array
    {
        // Miles con espacio o con coma ("34 800" o "34,800"); decimales con punto
        $figure = '/(S\/\.?\s*)?(\d{1,3}(?:[ ,\x{00A0}]\d{3})+(?!\d)|\d+)(\.\d+)?(\s*%)?/u';
        $value = fn (array $m) => (float) (preg_replace('/\D/', '', $m[2]) . ($m[3] ?? ''));

        // Concepto de cada cifra de los resultados: lo que la precede en su tramo (entre ; : , y paréntesis), y si ahí no
        // hay palabras con significado, el rótulo de la línea (lo que va antes de los dos puntos)
        $concepts = [];
        foreach (preg_split('/\R/u', $facts) as $line) {
            $label = trim((string) preg_replace('/^\s*-\s*/u', '', explode(':', $line)[0]));
            foreach (preg_split('/[;:(),]/u', $line) as $clause) {
                if (!preg_match_all($figure, $clause, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                // Las palabras del tramo (antes y después de la cifra: "2 719 unidades al mes") y el rótulo de la línea
                // ("Merma: se pierde el 2.00 %"); sin las cifras
                $clauseWords = trim((string) preg_replace($figure, ' ', $clause));
                $stems = array_values(array_unique([...$this->conceptStems($clauseWords), ...$this->conceptStems($label)]));
                foreach ($found as $m) {
                    if ($m[0][0] === '' || !preg_match('/\d/', $m[0][0])) {
                        continue;
                    }
                    $before = trim(substr($clause, 0, $m[0][1]));
                    $concepts[] = ['valor' => $value(array_map(fn ($g) => $g[0] ?? '', $m)), 'stems' => $stems, 'concepto' => $before !== '' ? $before : $label];
                }
            }
        }

        $wrong = [];
        $sentences = preg_split('/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ¿¡«"(])/u', trim($text)) ?: [];
        foreach ($sentences as $sentence) {
            $sentenceStems = $this->conceptStems($sentence);
            // Cada cifra se mira en su tramo de la oración ("el aporte propio es de S/ 40 000, mientras que el préstamo
            // es de S/ 63 000": los 40 000 van con "aporte", no con "préstamo"); si el tramo no nombra nada
            // ("…, con S/ 30 894"), en la oración completa
            // El concepto se nombra antes de la cifra o en su mismo tramo ("la planta de ósmosis, cuyo costo es de
            // S/ 25 000"), no después: por eso se acumulan los tramos anteriores de la oración, no los siguientes
            $clauses = preg_split('/,(?!\d{3})|;|\s(?:y|e|pero|mientras que|aunque|sin embargo)\s/u', $sentence) ?: [$sentence];
            $found = [];
            $before = [];
            foreach ($clauses as $clause) {
                $before = [...$before, ...$this->conceptStems($clause)];
                if (preg_match_all($figure, $clause, $inClause, PREG_SET_ORDER)) {
                    $stems = $before ?: $sentenceStems;
                    foreach ($inClause as $m) {
                        $found[] = [...$m, 'stems' => array_values(array_unique($stems))];
                    }
                }
            }
            foreach ($found as $m) {
                $inSentence = $m['stems'];
                $isData = trim($m[1] ?? '') !== '' || trim($m[4] ?? '') !== '' || ($m[3] ?? '') !== '';
                $amount = $value($m);
                // Solo montos en soles (en las respuestas del estudiante: las demás cifras coinciden por casualidad)
                if ($onlyMoney ? trim($m[1] ?? '') === '' : (!$isData && $amount < 100)) {
                    continue;
                }
                $owners = array_filter($concepts, fn ($c) => abs($c['valor'] - $amount) < 0.005);
                if (!$owners || array_filter($owners, fn ($c) => !$c['stems'] || array_intersect($c['stems'], $inSentence))) {
                    continue;
                }
                $wrong[trim($m[0])] = implode(' / ', array_unique(array_map(fn ($c) => $c['concepto'], $owners)));
            }
        }

        return $wrong;
    }

    // Período y base de un monto: "S/ 500 al mes" no es "S/ 500 anuales"; "S/ 80 por persona" no es "S/ 80 por grupo"
    private const PERIODOS = [
        'dia' => '/\b(diari[oa]s?|diariamente|al dia|por dia|cada dia|el dia)\b/u',
        'semana' => '/\b(semanal(es)?|semanalmente|a la semana|por semana|cada semana)\b/u',
        'mes' => '/\b(mensual(es)?|mensualmente|al mes|por mes|cada mes|el mes)\b/u',
        'anio' => '/\b(anual(es)?|anualmente|al ano|por ano|cada ano|el ano)\b/u',
    ];
    private const BASE = '/\bpor (persona|grupo|unidad|kilo|kg|litro|botell\w*|hora|noche|servicio|cliente|evento|sesion|visita|paquete|caja|docena|plato|metro)s?\b/u';

    /**
     * Montos que el estudiante escribió con un período o una base ("S/ 500 al mes", "S/ 80 por persona") y que la
     * redacción pone con otro ("S/ 500 anuales", "S/ 80 por grupo"). Solo cuenta cuando ambos lo dicen.
     *
     * @return array<string, string> [cifra en el texto => lo que dijo el estudiante]
     */
    public function periodMismatches(string $text, string $studentText): array
    {
        $student = $this->amountContexts($studentText);
        $wrong = [];
        foreach ($this->amountContexts($text) as $figure) {
            $said = array_filter($student, fn ($s) => abs($s['value'] - $figure['value']) < 0.005);
            if (!$said) {
                continue;
            }
            foreach (['periodo', 'base'] as $kind) {
                $mine = $figure[$kind];
                $theirs = array_values(array_unique(array_filter(array_column($said, $kind))));
                if ($mine !== null && $theirs && !in_array($mine, $theirs, true)) {
                    $wrong[$figure['text']] = 'por ' . implode(' o ', array_map(fn ($t) => $t === 'anio' ? 'año' : $t, $theirs));
                }
            }
        }

        return $wrong;
    }

    // Montos en soles del texto, con el período y la base que dice su frase (lo que está entre la coma o el punto
    // anterior y el siguiente)
    private function amountContexts(string $text): array
    {
        $result = [];
        foreach ($this->figuresIn($text) as $figure) {
            if (!str_starts_with($figure['text'], 'S/')) {
                continue;
            }
            $at = strpos($text, $figure['text']);
            if ($at === false) {
                continue;
            }
            // mb_strcut: el corte por bytes no parte una letra con tilde
            $before = preg_split('/[.;:,\n]/u', mb_strcut($text, max(0, $at - 60), min(60, $at))) ?: [''];
            $after = preg_split('/[.;,\n]|S\//u', mb_strcut($text, $at + strlen($figure['text']), 60)) ?: [''];
            $clause = mb_strtolower(\Illuminate\Support\Str::ascii(end($before) . ' ' . $after[0]));
            $periods = array_keys(array_filter(self::PERIODOS, fn ($p) => preg_match($p, $clause)));
            preg_match_all(self::BASE, $clause, $bases);
            $result[] = [
                'text' => $figure['text'],
                'value' => $figure['value'],
                'periodo' => count($periods) === 1 ? $periods[0] : null,
                'base' => count(array_unique($bases[1])) === 1 ? rtrim($bases[1][0], 's') : null,
            ];
        }

        return $result;
    }

    /**
     * Revisa una tabla que armó la IA desde el texto: corrige "cantidad × unitario = total" de cada fila y la fila
     * de totales (las sumas las hace el código), y quita las filas con cifras que no están en los orígenes. Si
     * habría que quitar la mitad de las filas o más, la tabla no sirve: devuelve null. Un total que escribió el
     * estudiante no se cambia.
     *
     * @return array{table: ?array, corregidas: string[], quitadas: string[]}
     */
    public function checkedTable(array $table, string $origins, string $studentText = ''): array
    {
        $columns = array_map(fn ($c) => mb_strtolower(\Illuminate\Support\Str::ascii((string) $c)), $table['columns'] ?? []);
        $rows = array_values(array_filter($table['rows'] ?? [], 'is_array'));
        $fixed = [];
        $removed = [];
        $isTotal = fn (array $row) => (bool) preg_match('/^\s*total\b/iu', \Illuminate\Support\Str::ascii((string) ($row[0] ?? '')));
        // Una cifra por celda: con más de una (o ninguna) la celda no se calcula
        $single = function ($cell): ?array {
            $figures = $this->figuresIn($this->plainCell((string) $cell));
            return count($figures) === 1 ? $figures[0] : null;
        };
        $write = fn ($cell, array $figure, float $value) => preg_replace('/' . preg_quote($figure['text'], '/') . '/u', (str_starts_with($figure['text'], 'S/') ? 'S/ ' : '') . $this->format($value) . ($figure['percent'] ? ' %' : ''), (string) $cell, 1);

        // Las sumas y productos de la tabla se comparan sin la tolerancia de las cifras redondas del texto
        $exact = fn (array $figure) => str_contains($figure['text'], '.') ? 0.006 : 0.51;
        // 1. Cantidad × unitario = total de la fila
        $find = fn (string $pattern, array $except = []) => collect($columns)->keys()->first(fn ($i) => !in_array($i, $except, true) && preg_match($pattern, $columns[$i]));
        $unit = $find('/unitari|por unidad/');
        $qty = $find('/cantidad|unidades|\bn(ro|umero)\b/', [$unit]);
        $total = $find('/total|importe|monto|subtotal|costo|precio/', [$unit, $qty]);
        $computed = [];
        if ($unit !== null && $qty !== null && $total !== null) {
            foreach ($rows as $r => $row) {
                if ($isTotal($row) || !($q = $single($row[$qty] ?? '')) || !($u = $single($row[$unit] ?? '')) || !($t = $single($row[$total] ?? ''))) {
                    continue;
                }
                $value = round($q['value'] * $u['value'], 2);
                $computed[] = ['result' => (string) $value];
                if (abs($value - $t['value']) > $exact($t) && !($studentText !== '' && $this->appearsIn($t['value'], $studentText))) {
                    $rows[$r][$total] = $write($row[$total], $t, $value);
                    $fixed[] = "{$t['text']} → " . $this->format($value);
                }
            }
        }

        // 2. Filas con cifras sin origen (la fila de totales se recalcula abajo)
        $kept = [];
        foreach ($rows as $row) {
            if (!$isTotal($row) && $this->untracedFigures(implode(' | ', array_map(fn ($c) => $this->plainCell((string) $c), $row)), $origins, $computed)) {
                $removed[] = (string) ($row[0] ?? '');
                continue;
            }
            $kept[] = $row;
        }
        $dataRows = array_filter($kept, fn ($row) => !$isTotal($row));
        if (!$dataRows || ($removed && count($removed) * 2 >= count($dataRows) + count($removed))) {
            return ['table' => null, 'corregidas' => $fixed, 'quitadas' => $removed];
        }

        // 3. Fila de totales: cada columna con cifras es la suma de las filas (sin años, períodos, códigos ni %)
        foreach ($kept as $r => $row) {
            if (!$isTotal($row)) {
                continue;
            }
            foreach ($row as $c => $cell) {
                if ($c === 0 || preg_match('/\b(ano|anio|year|periodo|mes|fecha|item|codigo|n[o°º])\b/u', $columns[$c] ?? '') || !($t = $single($cell)) || $t['percent']) {
                    continue;
                }
                $values = array_map(fn ($data) => $single($data[$c] ?? ''), $dataRows);
                // Solo si cada fila tiene una sola cifra o está vacía ("—")
                $blank = fn ($data) => trim(preg_replace('/[—\-–\s]/u', '', (string) ($data[$c] ?? ''))) === '';
                $usable = array_filter($values);
                $ok = count($usable) >= 2 && collect($dataRows)->every(fn ($data, $i) => $values[$i] !== null || $blank($data));
                if (!$ok) {
                    continue;
                }
                $sum = round(array_sum(array_column($usable, 'value')), 2);
                // Un total que escribió el estudiante no se cambia (su cálculo se revisa al validar su respuesta)
                if (abs($sum - $t['value']) > $exact($t) && !($studentText !== '' && $this->appearsIn($t['value'], $studentText))) {
                    $kept[$r][$c] = $write($cell, $t, $sum);
                    $fixed[] = "total {$t['text']} → " . $this->format($sum);
                }
            }
        }

        return ['table' => [...$table, 'rows' => array_values($kept)], 'corregidas' => $fixed, 'quitadas' => $removed];
    }

    // Una celda con miles separados por coma o espacio, lista para leer sus cifras
    private function plainCell(string $cell): string
    {
        return preg_replace('/(?<=\d)[\x{00A0}\x{202F}](?=\d{3}(?!\d))/u', ' ', $cell) ?? $cell;
    }

    // Une en un solo texto los orígenes que recibió la IA (textos y arreglos, como el historial)
    public function originsText(mixed ...$parts): string
    {
        $texts = [];

        array_walk_recursive($parts, function ($value) use (&$texts) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                $texts[] = (string) $value;
            }
        });

        return implode("\n", $texts);
    }

    // Cifras de un texto con su valor ("S/ 4,500" → 4500; "40 mil" → 40000) y su tolerancia de redondeo.
    // Con $onlyData se omiten las cifras que no son datos: años, numeración, apartados y cifras de uso común
    private function figuresIn(string $text, bool $onlyData = false): array
    {
        $pattern = '/(?<![\w.,\/:])(S\/\.?\s*)?(\d{1,3}(?:[,\x{00A0}\x{202F} ]\d{3})+|\d+)(?:\.(\d+))?(\s*(?:millones|millón|mil)\b)?(\s*%)?(?![\w\/:º°ª]|[.,]\d)/u';
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $figures = [];

        foreach ($matches as $match) {
            [$full, $offset] = $match[0];
            $currency = trim($match[1][0] ?? '') !== '';
            $integer = preg_replace('/\D/', '', $match[2][0]);
            $decimals = $match[3][0] ?? '';
            $scale = mb_strtolower(trim($match[4][0] ?? ''));
            $percent = trim($match[5][0] ?? '') !== '';

            $multiplier = match ($scale) { 'mil' => 1000, 'millones', 'millón' => 1000000, default => 1 };
            $value = (float) ($integer . ($decimals !== '' ? '.' . $decimals : '')) * $multiplier;

            if ($onlyData && $this->isNotData($text, $offset, $full, $value, $currency, $percent, $decimals, $scale)) {
                continue;
            }

            // Tolerancia: el redondeo del último dígito escrito; en cifras redondas ("40,000"), hasta un 2 %
            $exact = 0.5 * $multiplier * ($decimals !== '' ? 10 ** -strlen($decimals) : 1);
            $roundness = $decimals === '' ? 0.5 * $multiplier * 10 ** (strlen($integer) - strlen(rtrim($integer, '0'))) : 0;
            $tolerance = max($exact, min($roundness, 0.02 * abs($value))) + 1e-9;

            $figures[] = ['text' => trim($full), 'value' => $value, 'percent' => $percent, 'tolerance' => $tolerance];
        }

        return $figures;
    }

    private function isNotData(string $text, int $offset, string $full, float $value, bool $currency, bool $percent, string $decimals, string $scale): bool
    {
        $before = substr($text, max(0, $offset - 40), min(40, $offset));
        $after = substr($text, $offset + strlen($full), 2);
        $plain = !$currency && !$percent && $decimals === '' && $scale === '';

        // Años (2024), incluidos los de las citas (INEI, 2022)
        if ($plain && !str_contains($full, ',') && $value >= 1900 && $value <= 2100) {
            return true;
        }

        // Numeración de listas ("1. ", "2) ") y códigos o referencias ("capítulo 3", "tabla 2", "p. 45")
        if (preg_match('/(^|\n)\s*[-*•]?\s*$/u', $before) && preg_match('/^[.)]\s/u', $after)) {
            return true;
        }

        if (preg_match('/(\bp\.|\bpp\.|cap[ií]tulo|apartado|secci[oó]n|[ií]tem|pregunta|punto|fase|etapa|paso|nivel|tabla|figura|anexo|n\.?º|\bnro\.?|n[uú]mero)\s*$/iu', $before)) {
            return true;
        }

        // 0 y 1, cifras de uso común (12 meses, 24 horas) y el 100 %, sin moneda
        if ($currency || $scale !== '' || $decimals !== '') {
            return false;
        }

        return $value <= 1 || ($percent ? $value == 100 : in_array((int) $value, self::COMMON_FIGURES, true));
    }

    private function wordsToDigits(string $text): string
    {
        $pattern = '/\b(' . implode('|', array_keys(self::NUMBER_WORDS)) . ')\b/iu';

        return preg_replace_callback($pattern, fn ($m) => (string) self::NUMBER_WORDS[mb_strtolower($m[1])], $text) ?? $text;
    }

    public function evaluate(string $expression): float
    {
        // Separadores de miles que la IA a veces escribe dentro de la operación (1 560, 1_560) se quitan
        $this->expr = str_replace(
            ['×', '÷', '−', '–', ' ', "\u{00A0}", "\u{202F}", "\u{2009}", '_'],
            ['*', '/', '-', '-', '', '', '', '', ''],
            mb_strtolower($expression)
        );
        $this->pos = 0;

        if ($this->expr === '') {
            throw new \InvalidArgumentException('Expresión vacía');
        }

        $value = $this->parseExpression();

        if ($this->pos < strlen($this->expr)) {
            throw new \InvalidArgumentException("Carácter no válido en: {$expression}");
        }

        if (!is_finite($value)) {
            throw new \InvalidArgumentException("Resultado no válido en: {$expression}");
        }

        return $value;
    }

    public function format(float $value, ?int $decimals = null): string
    {
        if ($decimals === null) {
            $decimals = abs($value - round($value)) < 1e-9 ? 0 : 2;
        }

        $formatted = number_format($value, $decimals, '.', ',');

        return $formatted === '-0' ? '0' : $formatted;
    }

    // Si toda la operación es redondeo(x, n), el resultado se escribe con n decimales
    private function requestedDecimals(string $expression): ?int
    {
        if (preg_match('/^\s*redondeo\s*\((.*),\s*(\d+)\s*\)\s*$/iu', $expression, $match)) {
            return (int) $match[2];
        }

        return null;
    }

    // expresión := término (("+" | "-") término)*
    private function parseExpression(): float
    {
        $value = $this->parseTerm();

        while (($char = $this->peek()) === '+' || $char === '-') {
            $this->pos++;
            $right = $this->parseTerm();
            $value = $char === '+' ? $value + $right : $value - $right;
        }

        return $value;
    }

    // término := potencia (("*" | "/") potencia)*
    private function parseTerm(): float
    {
        $value = $this->parsePower();

        while (($char = $this->peek()) === '*' || $char === '/') {
            $this->pos++;
            $right = $this->parsePower();

            if ($char === '/' && abs($right) < 1e-12) {
                throw new \InvalidArgumentException('División entre cero');
            }

            $value = $char === '*' ? $value * $right : $value / $right;
        }

        return $value;
    }

    // potencia := unario ("^" potencia)?
    private function parsePower(): float
    {
        $base = $this->parseUnary();

        if ($this->peek() === '^') {
            $this->pos++;

            return $base ** $this->parsePower();
        }

        return $base;
    }

    // unario := ("-" | "+") unario | primario "%"*
    private function parseUnary(): float
    {
        $char = $this->peek();

        if ($char === '-' || $char === '+') {
            $this->pos++;
            $value = $this->parseUnary();

            return $char === '-' ? -$value : $value;
        }

        $value = $this->parsePrimary();

        while ($this->peek() === '%') {
            $this->pos++;
            $value /= 100;
        }

        return $value;
    }

    // primario := número | función "(" argumentos ")" | "(" expresión ")"
    private function parsePrimary(): float
    {
        $char = $this->peek();

        if ($char === '(') {
            $this->pos++;
            $value = $this->parseExpression();
            $this->expect(')');

            return $value;
        }

        if ($char !== null && (ctype_digit($char) || $char === '.')) {
            preg_match('/\d*\.?\d+|\d+\.?/A', $this->expr, $match, 0, $this->pos);
            $this->pos += strlen($match[0]);

            return (float) $match[0];
        }

        if (preg_match('/[a-z]+/A', $this->expr, $match, 0, $this->pos)) {
            $name = $match[0];

            if (!in_array($name, self::FUNCTIONS, true)) {
                throw new \InvalidArgumentException("Función desconocida: {$name}");
            }

            $this->pos += strlen($name);
            $this->expect('(');
            $args = [$this->parseExpression()];

            while ($this->peek() === ',' || $this->peek() === ';') {
                $this->pos++;
                $args[] = $this->parseExpression();
            }

            $this->expect(')');

            return $this->callFunction($name, $args);
        }

        throw new \InvalidArgumentException('Expresión incompleta');
    }

    private function callFunction(string $name, array $args): float
    {
        return match ($name) {
            'suma' => array_sum($args),
            'promedio' => array_sum($args) / count($args),
            'redondeo' => round($args[0], (int) ($args[1] ?? 0)),
            'min' => min($args),
            'max' => max($args),
            'van' => $this->npv($args),
            'tir' => $this->irr($args),
        };
    }

    // van(tasa, inversión, flujo1, flujo2…) = -inversión + Σ flujo_t / (1 + tasa)^t
    private function npv(array $args): float
    {
        if (count($args) < 3) {
            throw new \InvalidArgumentException('van necesita tasa, inversión y al menos un flujo');
        }

        [$rate, $investment] = $args;

        return $this->npvAt($rate, $investment, array_slice($args, 2));
    }

    private function npvAt(float $rate, float $investment, array $flows): float
    {
        $value = -abs($investment);

        foreach ($flows as $t => $flow) {
            $value += $flow / ((1 + $rate) ** ($t + 1));
        }

        return $value;
    }

    // tir(inversión, flujo1, flujo2…): la tasa con la que el VAN es cero (por bisección)
    private function irr(array $args): float
    {
        if (count($args) < 2) {
            throw new \InvalidArgumentException('tir necesita inversión y al menos un flujo');
        }

        $investment = array_shift($args);
        $low = -0.99;
        $high = 10.0;

        $npvLow = $this->npvAt($low, $investment, $args);
        $npvHigh = $this->npvAt($high, $investment, $args);

        if ($npvLow * $npvHigh > 0) {
            throw new \InvalidArgumentException('La TIR no existe para estos flujos');
        }

        for ($i = 0; $i < 200; $i++) {
            $mid = ($low + $high) / 2;
            $npvMid = $this->npvAt($mid, $investment, $args);

            if (abs($npvMid) < 1e-7) {
                break;
            }

            if ($npvLow * $npvMid < 0) {
                $high = $mid;
            } else {
                $low = $mid;
                $npvLow = $npvMid;
            }
        }

        return $mid;
    }

    private function peek(): ?string
    {
        return $this->expr[$this->pos] ?? null;
    }

    private function expect(string $char): void
    {
        if ($this->peek() !== $char) {
            throw new \InvalidArgumentException("Se esperaba \"{$char}\"");
        }

        $this->pos++;
    }
}
