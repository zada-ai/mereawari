<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;

class DocumentFieldExtractorService
{
    /**
     * Keywords used to detect the document type from raw OCR text, weighted
     * by how strongly each phrase implies that specific type. Strong/unique
     * phrases (e.g. "national identity card") score high; weak phrases that
     * can legitimately appear on *other* document types too (e.g. a bare
     * "cnic" substring, which shows up as a reference field on driving
     * licenses) score low so they can't hijack detection on their own.
     */
    protected array $typeKeywords = [
        'CNIC' => [
            'national identity card' => 10,
            'islamic republic of pakistan' => 8,
            'nadra' => 8,
            'identity card' => 5,
            'identity number' => 5,
            'father name' => 3,
            "father's name" => 3,
            'husband name' => 3,
            "husband's name" => 3,
            'cnic' => 1,
        ],

        'Driving License' => [
            'driving licence' => 10,
            'driving license' => 10,
            'motor driving' => 8,
            'traffic police' => 6,
            'motor vehicle ordinance' => 6,
            'transport authority' => 4,
            'license no' => 3,
            'licence no' => 3,
            'licenso no' => 3, // common OCR misread of "License No."
        ],

        'Vehicle Registration Book' => [
            'registration certificate' => 8,
            'registration book' => 8,
            'motor registration authority' => 8,
            'vehicle registration' => 6,
            'excise and taxation' => 6,
            'chassis no' => 5,
            'engine no' => 5,
        ],

        'Police Clearance Certificate' => [
            'police clearance' => 10,
            'character certificate' => 8,
            'clearance certificate' => 6,
            'no objection certificate' => 5,
        ],

        'Vehicle Fitness Certificate' => [
            'fitness certificate' => 10,
            'certificate of fitness' => 8,
            'vehicle fitness' => 8,
        ],

        'Proof of Address' => [
            'utility bill' => 8,
            'electricity bill' => 8,
            'gas bill' => 8,
            'water bill' => 8,
            'wapda' => 6,
            'sui southern' => 6,
            'sui northern' => 6,
            'k-electric' => 6,
            'consumer number' => 5,
            'billing month' => 5,
        ],

        'SECP Certificate' => [
            'securities and exchange commission' => 10,
            'certificate of incorporation' => 8,
            'incorporation certificate' => 8,
            'registrar of companies' => 6,
            'cuin' => 5,
            'secp' => 3,
        ],
    ];

    /**
     * Minimum combined score a type needs before we trust the detection.
     * Keeps a single weak/generic keyword (score 1-2) from being treated
     * as a confident match.
     */
    protected int $minDetectionScore = 3;

    /**
     * Region/province names printed on Pakistani vehicle number plates.
     */
    protected array $plateRegions = [
        'Punjab', 'Sindh', 'Khyber Pakhtunkhwa', 'Balochistan',
        'Islamabad', 'Azad Kashmir', 'Gilgit Baltistan',
    ];

    /**
     * Common fields + label variants that can appear across any document type.
     */
    protected array $commonLabels = [
        'name'           => ['name'],
        'father_name'    => ['father name', "father's name", 'husband name', "husband's name", 's/o', 'w/o', 'd/o'],
        'gender'         => ['gender', 'sex'],
        'nationality'    => ['nationality'],
        'country'        => ['country of stay', 'country'],
        'address'        => ['present address', 'permanent address', 'address'],
        'place_of_birth' => ['place of birth', 'birth place'],
        'place_of_issue' => ['place of issue', 'issuing authority', 'authority'],
        'blood_group'    => ['blood group'],
        'phone_number'   => ['phone no', 'phone number', 'mobile no', 'contact no'],
        'signature'      => ['signature'],
    ];

    /**
     * Fields specific to a document type, merged in only when relevant.
     * Expanded to capture as much usable data per document as possible,
     * not just the field needed for auto-approve matching.
     */
    protected array $typeSpecificLabels = [
        'CNIC' => [
            'identity_number'            => ['identity number', 'cnic no', 'cnic'],
            'family_registration_number' => ['family registration number', 'frn'],
            'date_of_birth'              => ['date of birth', 'dob'],
            'identity_card_type'         => ['identity card type', 'card type'],
        ],

        'Driving License' => [
            'license_number'    => ['license no', 'licence no', 'licenso no', 'dl no'],
            'cnic_number'       => ['cnic no', 'cnic'],
            'height'            => ['height'],
            'vehicle_category'  => ['category', 'class of vehicle', 'vehicle class'],
            'license_type'      => ['license type', 'licence type', 'type of license'],
            'badge_number'      => ['badge no', 'badge number'],
            'issuing_authority' => ['licensing authority', 'issuing authority', 'transport authority'],
            'restrictions'      => ['restriction', 'restrictions'],
        ],

        'Vehicle Registration Book' => [
            'registration_number'    => ['registration no', 'reg no', 'regn no'],
            'engine_number'          => ['engine no', 'engine number'],
            'chassis_number'         => ['chassis no', 'chassis number'],
            'make'                   => ['make'],
            'model'                  => ['model'],
            'color'                  => ['color', 'colour'],
            'owner_name'             => ["registered owner's name", 'owner name', 'owner'],
            'seating_capacity'       => ['seating capacity'],
            'engine_capacity'        => ['engine capacity', 'cc'],
            'vehicle_type'           => ['vehicle type', 'type of vehicle', 'body type'],
            'horsepower'             => ['horse power', 'hp'],
            'registration_authority' => ['registration authority', 'excise and taxation', 'motor registration authority'],
            'invoice_value'          => ['invoice value', 'value'],
            'token_tax_valid_upto'   => ['token tax', 'tax valid upto', 'tax validity'],
            'fuel_type'              => ['fuel type', 'fuel'],
        ],

        'Police Clearance Certificate' => [
            'certificate_number' => ['certificate no', 'pcc no', 'reference no', 'ref no'],
            'applicant_name'     => ['name of applicant', 'applicant name'],
            'passport_number'    => ['passport no', 'passport number'],
            'purpose'            => ['purpose of certificate', 'purpose'],
            'police_station'     => ['reporting police station', 'police station'],
            'issuing_office'     => ['issuing office', 'issued by', 'district'],
        ],

        'Vehicle Fitness Certificate' => [
            'certificate_number'          => ['fitness certificate no', 'certificate no', 'ref no'],
            'vehicle_registration_number' => ['registration no', 'reg no', 'regn no'],
            'inspector_name'              => ['inspecting officer', 'inspector name', 'inspector'],
            'inspection_station'          => ['inspection station', 'testing station'],
            'fitness_valid_upto'          => ['fitness valid upto', 'valid upto', 'valid until'],
        ],

        'Proof of Address' => [
            'consumer_number'  => ['consumer no', 'consumer number', 'account no', 'account number'],
            'meter_number'     => ['meter no', 'meter number'],
            'billing_month'    => ['billing month', 'bill month'],
            'reference_number' => ['reference no', 'reference number'],
            'amount_due'       => ['amount due', 'total amount', 'payable amount', 'bill amount'],
            'due_date'         => ['due date', 'payable by', 'pay by'],
            'tariff'           => ['tariff rate', 'tariff'],
            'utility_provider' => ['wapda', 'sui southern', 'sui northern', 'k-electric', 'company name'],
        ],

        'SECP Certificate' => [
            'cuin'               => ['cuin', 'incorporation no', 'incorporation number', 'registration no'],
            'company_name'       => ['company name', 'name of company'],
            'company_type'       => ['company type', 'type of company', 'nature of business'],
            'incorporation_date' => ['date of incorporation', 'incorporation date'],
            'registered_office'  => ['registered office', 'registered address'],
            'directors'          => ['director', 'directors'],
        ],
    ];

    /**
     * Date fields + label variants, applicable across all document types.
     */
    protected array $dateLabels = [
        'date_of_birth' => ['date of birth', 'dob', 'birth date'],
        'issue_date'    => ['date of issue', 'issue date', 'issued on', 'registration date'],
        'expiry_date'   => ['date of expiry', 'expiry date', 'valid until', 'valid upto', 'validity'],
    ];

    /**
     * Fields that legitimately wrap across multiple OCR lines and should
     * have continuation lines stitched back together.
     */
    protected array $multilineFields = ['address', 'registered_office'];

    /**
     * @param string      $ocrText  Raw OCR text (front + back combined, if applicable).
     * @param string|null $typeHint Force a specific document type instead of auto-detecting.
     *                              Must be one of the keys in $typeKeywords, or
     *                              'Vehicle Number Plate'.
     */
    public function extract(string $ocrText, ?string $typeHint = null): array
    {
        $hintType = null;
        if($typeHint){
            $hintType = match ($typeHint) {
                'Driver CNIC' => 'CNIC',
                'Driving License' => 'Driving License',
                'Vehicle Number Plate Picture' => 'Vehicle Number Plate',
                'Vehicle Registration Book/Card' => 'Vehicle Registration Book',
                'Police Clearance Certificate' => 'Police Clearance Certificate',
                'Vehicle Fitness Certificate' => 'Vehicle Fitness Certificate',
                'Franchiser CNIC' => 'CNIC',
                'Police Character Certificate' => 'Police Clearance Certificate',
                'Proof of Address — utility bill' => 'Proof of Address',
                'Utilite Bill Copy (For Adress confirmation )' => 'Proof of Address',
                'SECP Certificate / Incorporation Documents' => 'SECP Certificate',
                'Owner CNIC' => 'CNIC',
                'Police Character Certificate / Verification' => 'Police Clearance Certificate',
                'CNIC' => 'CNIC',
                default => '',
            };
        }

        $documentType = $hintType ?? $this->detectDocumentType($ocrText);

        if ($documentType === 'Vehicle Number Plate') {
            return $this->extractNumberPlate($ocrText);
        }

        $lines = $this->normalizeLines($ocrText);

        $labelMap = $this->commonLabels;
        if (isset($this->typeSpecificLabels[$documentType])) {
            $labelMap = array_merge($labelMap, $this->typeSpecificLabels[$documentType]);
        } else {
            // Unknown type: merge every type-specific map so we still try to catch fields
            foreach ($this->typeSpecificLabels as $map) {
                $labelMap = array_merge($labelMap, $map);
            }
        }

        $fields = ['document_type' => $documentType];

        foreach ($labelMap as $key => $labels) {
            $fields[$key] = in_array($key, $this->multilineFields, true)
                ? $this->extractMultilineValue($lines, $labels)
                : $this->extractLabeledValue($lines, $labels);
        }

        // Two-column layouts (e.g. "Gender | Country of Stay" printed side
        // by side, which OCR flattens into label, label, value, value) get
        // a second pass so fields the line-by-line scan above missed —
        // or filled with the wrong neighbouring value — get corrected.
        $pairHints = array_filter(
            $this->extractTwoColumnPairs($lines, $labelMap),
            fn ($v) => $v !== null
        );
        $fields = array_merge($fields, $pairHints);

        // Fallback: if no type's "number" field was found via labels, try
        // format-based regex detection.
        if (empty(array_filter([
            $fields['identity_number'] ?? null,
            $fields['license_number'] ?? null,
            $fields['registration_number'] ?? null,
            $fields['certificate_number'] ?? null,
            $fields['reference_number'] ?? null,
            $fields['cuin'] ?? null,
        ]))) {
            $guessed = $this->guessDocumentNumber($ocrText, $documentType);
            if ($guessed) {
                $fields['document_number_guess'] = $guessed;
            }
        }

        $fields = array_merge($fields, $this->extractDates($ocrText, $lines));

        // Unified identity/registration number across all document types —
        // used by the controller for the auto-approve comparison regardless
        // of which document type was uploaded.
        $fields['identify_number'] = $fields['identity_number']
            ?? $fields['license_number']
            ?? $fields['registration_number']
            ?? $fields['certificate_number']
            ?? $fields['reference_number']
            ?? $fields['cuin']
            // ?? $fields['document_number_guess']
            ?? null;

        if($hintType == 'CNIC'){
            if (!str_contains(strtolower($ocrText), 'national identity card')) {
                $fields['document_type'] = 'invalid';
            }

            if($fields['identify_number'] == null || !preg_match('/^\d{5}-\d{7}-\d{1}$/', $fields['identify_number'])){
                $fields['identify_number'] = $this->cnicRegularExpression($ocrText);
            }
        }

        if($hintType == 'Driving License'){
            if (!str_contains(strtolower($ocrText), 'traffic police')) {
                $fields['document_type'] = 'invalid';
            }
            if($fields['identify_number'] == null && !preg_match('/^[A-Z]{2}-\d{2}-\d{5}$/', $fields['identify_number'])){
                $fields['identify_number'] = $this->licenseRegularExpression($ocrText);
            }
        }


        $fields['ocr_text'] = $ocrText;
        return $fields;
    }

    protected function licenseRegularExpression(string $text): ?string
    {
        // Match formats like:
        // LE-26-84158
        // LE - 26 - 84158
        // LE-26 -84158
        if (preg_match(
            '/\b([A-Z]{2})\s*-\s*(\d{2})\s*-\s*(\d{5})\b/i',
            $text,
            $matches
        )) {
            return strtoupper(
                $matches[1] . '-' . $matches[2] . '-' . $matches[3]
            );
        }

        if (preg_match('/\b(\d{6})\s*\/\s*([A-Z]{3})\b/i', $text, $matches)) {
            return $matches[1] . '/' . strtoupper($matches[2]);
        }

        return null;
    }

    protected function cnicRegularExpression(string $text): ?string
    {
        // Match CNIC format: 35201-7216951-9
        if (preg_match('/\b\d{5}-\d{7}-\d{1}\b/', $text, $matches)) {
            return $matches[0];
        }

        return null;
    }

    protected function normalizeLines(string $text): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();
    }

    protected function detectDocumentType(string $text): string
    {
        $lower = Str::lower($text);
        $scores = [];

        foreach ($this->typeKeywords as $type => $needles) {
            $score = 0;

            foreach ($needles as $needle => $weight) {
                if (Str::contains($lower, $needle)) {
                    $score += $weight;
                }
            }

            if ($score > 0) {
                $scores[$type] = $score;
            }
        }

        if (!empty($scores)) {
            arsort($scores);
            $best = array_key_first($scores);

            if ($scores[$best] >= $this->minDetectionScore) {
                return $best;
            }
        }

        if ($this->looksLikeNumberPlate($text)) {
            return 'Vehicle Number Plate';
        }

        return 'Unknown';
    }

    /**
     * Number plates have almost no text and no "label: value" structure, so
     * they can't be detected the same way as the other document types. We
     * instead look for the shape of a plate: a short block of text with an
     * alphabetic region/series code and a numeric block, usually alongside
     * a province name.
     */
    protected function looksLikeNumberPlate(string $text): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return false;
        }

        $wordCount = str_word_count(preg_replace('/[^A-Za-z0-9]+/', ' ', $trimmed));
        if ($wordCount === 0 || $wordCount > 10) {
            return false; // plates carry very little text; real documents never look this sparse
        }

        $upper = Str::upper($trimmed);
        $hasAlphaCode = (bool) preg_match('/\b[A-Z]{2,4}\b/', $upper);
        $hasNumberBlock = (bool) preg_match('/\b\d{2,5}\b/', $upper);
        $hasRegionWord = Str::contains(Str::lower($trimmed), array_map('mb_strtolower', $this->plateRegions));

        return $hasAlphaCode && $hasNumberBlock && ($hasRegionWord || preg_match('/\d.*\d/s', $upper));
    }

    protected function extractNumberPlate(string $text): array
    {
        $upper = Str::upper($text);

        $province = null;
        foreach ($this->plateRegions as $region) {
            if (Str::contains(Str::lower($text), Str::lower($region))) {
                $province = $region;
                break;
            }
        }

        $registrationCode = null;
        $registrationYear = null;
        if (preg_match('/\b([A-Z]{2,4})\s*[-:]?\s*(\d{1,2})\b/', $upper, $m)) {
            $registrationCode = $m[1];
            $registrationYear = $m[2];
        }

        // The running plate number is the longest standalone 3-5 digit
        // block that isn't the short registration-year block above.
        $plateNumber = null;
        if (preg_match_all('/\b\d{3,5}\b/', $upper, $matches) && !empty($matches[0])) {
            $plateNumber = collect($matches[0])->last();
        }

        $fullPlateNumber = collect([$registrationCode, $registrationYear, $plateNumber])
            ->filter()
            ->implode('-');

        return [
            'document_type'      => 'Vehicle Number Plate',
            'province'           => $province,
            'registration_code'  => $registrationCode,
            'registration_year'  => $registrationYear,
            'plate_number'       => $plateNumber,
            'full_plate_number'  => $fullPlateNumber !== '' ? $fullPlateNumber : null,
            'identify_number'    => $plateNumber,
        ];
    }

    /**
     * Format-based fallback when label-scanning doesn't find a document number.
     */
    protected function guessDocumentNumber(string $text, ?string $documentType): ?string
    {
        $patterns = match ($documentType) {
            'CNIC' => ['/\d{5}-?\d{7}-?\d{1}/'],

            'Driving License' => ['/\b[A-Z0-9]{4,15}\b/'],

            'Vehicle Registration Book' => [
                '/\b[A-Z]{2,3}[-\s]?\d{2,4}\b/',
                '/\b[A-HJ-NPR-Z0-9]{11,17}\b/', // chassis-like
            ],

            'Police Clearance Certificate',
            'Vehicle Fitness Certificate' => [
                '/\b[A-Z0-9\/-]{5,20}\b/',
            ],

            'Proof of Address' => [
                '/\b\d{6,14}\b/', // consumer/account number
            ],

            'SECP Certificate' => [
                '/\bCUIN[:\s-]*\d{4,8}\b/i',
                '/\b\d{4,8}\b/',
            ],

            default => [
                '/\d{5}-?\d{7}-?\d{1}/',
                '/\b[A-Z]{1,2}\d{6,8}\b/',
            ],
        };

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                return $m[0];
            }
        }

        return null;
    }

    /**
     * Strips the leading colon/dash/period noise OCR leaves behind when a
     * label and its value are split across lines (e.g. "Name" \n
     * ":MUHAMMAD DILSHAN"), and collapses to null if nothing meaningful remains.
     */
    protected function cleanValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        $value = ltrim($value, ": -–—.\t");
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    protected function extractLabeledValue(array $lines, array $labels): ?string
    {
        // Check longer, more specific label variants before shorter ones so
        // e.g. "country of stay" is matched as a whole before the generic
        // "country" substring inside it grabs a bogus partial value.
        $labels = collect($labels)->sortByDesc(fn ($l) => strlen($l))->values()->all();

        foreach ($lines as $index => $line) {
            $lower = Str::lower($line);

            foreach ($labels as $label) {
                if (!Str::contains($lower, $label)) {
                    continue;
                }

                // "Label: value" on same line
                if (Str::contains($line, ':')) {
                    $remainder = $this->cleanValue(Str::after($line, ':'));
                    if ($remainder !== null) {
                        return $remainder;
                    }
                }

                // "Label value" without colon — strip the label text out
                $pos = stripos($line, $label);
                if ($pos !== false) {
                    $afterLabel = $this->cleanValue(substr($line, $pos + strlen($label)));
                    if ($afterLabel !== null && Str::lower($afterLabel) !== $lower) {
                        return $afterLabel;
                    }
                }

                // Otherwise take the next non-empty line
                if (isset($lines[$index + 1]) && !$this->looksLikeLabel($lines[$index + 1])) {
                    $value = $this->cleanValue($lines[$index + 1]);
                    if ($value !== null) {
                        return $value;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Some fields (addresses, registered office, etc.) legitimately wrap
     * across multiple OCR lines. Locate the line the base value came from
     * and keep appending following lines until one looks like a label.
     */
    protected function extractMultilineValue(array $lines, array $labels, int $maxContinuationLines = 2): ?string
    {
        $value = $this->extractLabeledValue($lines, $labels);
        if ($value === null) {
            return null;
        }

        foreach ($lines as $index => $line) {
            if (!Str::contains(Str::lower($line), Str::lower($value))) {
                continue;
            }

            $collected = [$value];
            for ($i = 1; $i <= $maxContinuationLines; $i++) {
                $next = $lines[$index + $i] ?? null;
                if ($next === null || $this->looksLikeLabel($next)) {
                    break;
                }
                $collected[] = trim($next);
            }

            return implode(' ', $collected);
        }

        return $value;
    }

    /**
     * Rough guard so we don't return another label line (e.g. "Gender") as
     * the value for the previous label (e.g. "Name").
     */
    protected function looksLikeLabel(string $line): bool
    {
        $typeLabelArrays = [];
        foreach ($this->typeSpecificLabels as $labelsForType) {
            foreach ($labelsForType as $labelList) {
                $typeLabelArrays[] = $labelList;
            }
        }

        $allLabels = array_merge(
            ...array_values($this->commonLabels),
            ...array_values($this->dateLabels),
            ...$typeLabelArrays
        );

        $lower = Str::lower(trim($line, " :\-"));

        if ($lower === '') {
            return false;
        }

        foreach ($allLabels as $label) {
            if (Str::startsWith($lower, $label)) {
                return true;
            }
        }

        // Short lines that merely *contain* a known label word are probably
        // a label/section header (e.g. "Licensing Authority") rather than a
        // data value — but only apply this loosely for short lines, since a
        // long address line can innocently contain a label word too.
        if (str_word_count($lower) <= 4) {
            foreach ($allLabels as $label) {
                if (Str::contains($lower, $label)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Recovers fields from two-column layouts that OCR flattens into
     * "label, label, value, value" (e.g. a CNIC's "Gender | Country of
     * Stay" row followed by "M | Pakistan"). Values found this way override
     * whatever the single-column scan above produced for the same keys,
     * since a confirmed label-label-value-value block is more reliable than
     * a single label grabbing an unrelated neighbouring line.
     */
    protected function extractTwoColumnPairs(array $lines, array $labelMap): array
    {
        $labelToKey = [];
        foreach ($labelMap as $key => $labels) {
            foreach ($labels as $label) {
                $labelToKey[$label] = $key;
            }
        }
        uksort($labelToKey, fn ($a, $b) => strlen($b) <=> strlen($a));

        $matchKey = function (string $line) use ($labelToKey) {
            $lower = Str::lower(trim($line, " :\-"));
            foreach ($labelToKey as $label => $key) {
                if ($lower === $label || Str::startsWith($lower, $label . ' ')) {
                    return $key;
                }
            }
            return null;
        };

        $pairs = [];
        $count = count($lines);

        for ($i = 0; $i < $count - 3; $i++) {
            $key1 = $matchKey($lines[$i]);
            $key2 = $matchKey($lines[$i + 1]);

            if ($key1 && $key2
                && !$this->looksLikeLabel($lines[$i + 2])
                && !$this->looksLikeLabel($lines[$i + 3])
            ) {
                $pairs[$key1] = $this->cleanValue($lines[$i + 2]);
                $pairs[$key2] = $this->cleanValue($lines[$i + 3]);
            }
        }

        return $pairs;
    }

    protected function extractDates(string $text, array $lines): array
    {
        // $pattern = '/\b\d{1,2}[\/\.\-]\d{1,2}[\/\.\-]\d{2,4}\b|\b\d{4}[\/\.\-]\d{1,2}[\/\.\-]\d{1,2}\b|\b\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}\b/';

        $pattern = '/\b\d{1,2}[\/\.\-]\d{1,2}[\/\.\-]\d{2,4}\b'
        . '|\b\d{4}[\/\.\-]\d{1,2}[\/\.\-]\d{1,2}\b'
        . '|\b\d{1,2}[\s\-\/]+[A-Za-z]{3,9}[\s\-\/]+\d{2,4}\b/';

        $result = array_fill_keys(array_keys($this->dateLabels), null);

        // Pass 1: label-based
        foreach ($lines as $index => $line) {
            $lower = Str::lower($line);

            foreach ($this->dateLabels as $key => $labels) {
                if ($result[$key] !== null) {
                    continue;
                }

                foreach ($labels as $label) {
                    if (!Str::contains($lower, $label)) {
                        continue;
                    }

                    $candidates = [$line, $lines[$index + 1] ?? ''];
                    foreach ($candidates as $candidate) {
                        if (preg_match($pattern, $candidate, $m) && $this->isParsableDate($m[0])) {
                            $result[$key] = Carbon::parse($m[0])->format('Y-m-d');
                            break 2;
                        }
                    }
                }
            }
        }

        // Pass 2: chronological fallback for whatever wasn't found
        if (in_array(null, $result, true)) {
            preg_match_all($pattern, $text, $matches);

            $parsed = collect($matches[0])
                ->filter(fn ($d) => $this->isParsableDate($d))
                ->map(fn ($d) => Carbon::parse($d))
                ->unique(fn ($d) => $d->format('Y-m-d'))
                ->sort()
                ->values();

            if ($parsed->count() >= 1 && $result['date_of_birth'] === null) {
                $result['date_of_birth'] = $parsed->first()?->format('Y-m-d');
            }
            if ($parsed->count() >= 2) {
                if ($result['issue_date'] === null) {
                    $result['issue_date'] = $parsed->get($parsed->count() - 2)?->format('Y-m-d');
                }
                if ($result['expiry_date'] === null) {
                    $result['expiry_date'] = $parsed->last()?->format('Y-m-d');
                }
            }
        }

        return $result;
    }

    protected function isParsableDate(string $value): bool
    {
        try {
            Carbon::parse($value);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
