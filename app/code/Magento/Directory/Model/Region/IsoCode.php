<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Model\Region;

/**
 * Match the default Directory region codes to ISO 3166-2 without changing stored codes.
 */
class IsoCode
{
    /**
     * Seeded codes that already use a valid suffix or a full code, checked against iso-codes 4.20.1.
     * Restrict aliases to known pairs so custom values and postal codes such as US military AE stay literal.
     */
    private const SUFFIXES = [
        'AL' => ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'],
        'AR' => [
            'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'J', 'K', 'L', 'M', 'N', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W',
            'X', 'Y', 'Z',
        ],
        'AU' => ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'],
        'BE' => ['BRU', 'VAN', 'VBR', 'VLI', 'VOV', 'VWV', 'WBR', 'WHT', 'WLG', 'WLX', 'WNA'],
        'BG' => [
            '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13', '14', '15', '16', '17',
            '18', '19', '20', '21', '22', '23', '24', '25', '26', '27', '28',
        ],
        'BO' => ['B', 'C', 'H', 'L', 'N', 'O', 'P', 'S', 'T'],
        'BR' => [
            'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI',
            'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
        ],
        'BY' => ['BR', 'HM', 'HO', 'HR', 'MA', 'MI', 'VI'],
        'CA' => ['AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT'],
        'CH' => [
            'AG', 'AI', 'AR', 'BE', 'BL', 'BS', 'FR', 'GE', 'GL', 'GR', 'JU', 'LU', 'NE', 'NW', 'OW', 'SG', 'SH',
            'SO', 'SZ', 'TG', 'TI', 'UR', 'VD', 'VS', 'ZG', 'ZH',
        ],
        'CL' => ['AI', 'AN', 'AP', 'AR', 'AT', 'BI', 'CO', 'LI', 'LL', 'LR', 'MA', 'ML', 'NB', 'RM', 'TA', 'VS'],
        'CN' => [
            'AH', 'BJ', 'CQ', 'FJ', 'GD', 'GS', 'GX', 'GZ', 'HA', 'HB', 'HE', 'HI', 'HK', 'HL', 'HN', 'JL', 'JS',
            'JX', 'LN', 'MO', 'NM', 'NX', 'QH', 'SC', 'SD', 'SH', 'SN', 'SX', 'TJ', 'TW', 'XJ', 'XZ', 'YN', 'ZJ',
        ],
        'CO' => [
            'AMA', 'ANT', 'ARA', 'ATL', 'BOL', 'BOY', 'CAL', 'CAQ', 'CAS', 'CAU', 'CES', 'CHO', 'COR', 'CUN', 'DC',
            'GUA', 'GUV', 'LAG', 'MAG', 'MET', 'NAR', 'NSA', 'PUT', 'QUI', 'RIS', 'SAN', 'SAP', 'SUC', 'TOL', 'VAC',
            'VAU', 'VID',
        ],
        'CR' => ['SJ'],
        'CZ' => ['10', '20', '31', '32', '41', '42', '51', '52', '53', '63', '64', '71', '72', '80'],
        'DK' => ['81', '82', '83', '84', '85'],
        'EC' => [
            'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'L', 'M', 'N', 'O', 'P', 'R', 'S', 'SD', 'SE', 'T', 'U', 'W',
            'X', 'Y', 'Z',
        ],
        'EE' => ['37', '39', '74', '84'],
        'ES' => ['AN', 'AR', 'BI', 'CL', 'CM', 'CN', 'CT', 'EX', 'GA', 'M', 'MC', 'NC', 'O', 'PV', 'S', 'V'],
        'FR' => [
            '10', '11', '12', '13', '14', '15', '16', '17', '18', '19', '20R', '21', '22', '23', '24', '25', '26',
            '27', '28', '29', '2A', '2B', '30', '31', '32', '33', '34', '35', '36', '37', '38', '39', '40', '41',
            '42', '43', '44', '45', '46', '47', '48', '49', '50', '51', '52', '53', '54', '55', '56', '57', '58',
            '59', '60', '61', '62', '63', '64', '65', '66', '67', '68', '69', '69M', '6AE', '70', '71', '72', '73',
            '74', '76', '77', '78', '79', '80', '81', '82', '83', '84', '85', '86', '87', '88', '89', '90', '91',
            '92', '93', '94', '95', '971', '972', '973', '974', '976', 'ARA', 'BFC', 'BL', 'BRE', 'CP', 'CVL', 'GES',
            'HDF', 'IDF', 'MF', 'NAQ', 'NC', 'NOR', 'OCC', 'PAC', 'PDL', 'PF', 'PM', 'TF', 'WF',
        ],
        'GR' => ['69', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'],
        'GY' => ['BA', 'CU', 'DE', 'EB', 'ES', 'MA', 'PM', 'PT', 'UD', 'UT'],
        'HR' => [
            '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13', '14', '15', '16', '17',
            '18', '19', '20', '21',
        ],
        'IN' => [
            'AN', 'AP', 'AR', 'AS', 'BR', 'CH', 'DL', 'GA', 'GJ', 'HP', 'HR', 'JH', 'JK', 'KA', 'KL', 'LA', 'LD',
            'MH', 'ML', 'MN', 'MP', 'MZ', 'NL', 'PB', 'PY', 'RJ', 'SK', 'TN', 'TR', 'UP', 'WB',
        ],
        'IT' => [
            '21', '23', '25', '32', '34', '36', '42', '45', '52', '55', '57', '62', '65', '67', '72', '75', '77',
            '78', '82', '88', 'AG', 'AL', 'AN', 'AP', 'AQ', 'AR', 'AT', 'AV', 'BA', 'BG', 'BI', 'BL', 'BN', 'BO',
            'BR', 'BS', 'BT', 'BZ', 'CA', 'CB', 'CE', 'CH', 'CL', 'CN', 'CO', 'CR', 'CS', 'CT', 'CZ', 'EN', 'FC',
            'FE', 'FG', 'FI', 'FM', 'FR', 'GE', 'GO', 'GR', 'IM', 'IS', 'KR', 'LC', 'LE', 'LI', 'LO', 'LT', 'LU',
            'MB', 'MC', 'ME', 'MI', 'MN', 'MO', 'MS', 'MT', 'NA', 'NO', 'NU', 'OR', 'PA', 'PC', 'PD', 'PE', 'PG',
            'PI', 'PN', 'PO', 'PR', 'PT', 'PU', 'PV', 'PZ', 'RA', 'RC', 'RE', 'RG', 'RI', 'RM', 'RN', 'RO', 'SA',
            'SI', 'SO', 'SP', 'SR', 'SS', 'SU', 'SV', 'TA', 'TE', 'TN', 'TO', 'TP', 'TR', 'TS', 'TV', 'UD', 'VA',
            'VB', 'VC', 'VE', 'VI', 'VR', 'VT', 'VV',
        ],
        'LT' => ['AL', 'KL', 'KU', 'MR', 'PN', 'SA', 'TA', 'TE', 'UT', 'VL'],
        'LV' => ['111', '112', 'DGV', 'JEL', 'JUR', 'LPX', 'REZ', 'RIX', 'VEN'],
        'MX' => [
            'AGU', 'BCN', 'BCS', 'CAM', 'CHH', 'CHP', 'CMX', 'COA', 'COL', 'DUR', 'GRO', 'GUA', 'HID', 'JAL', 'MEX',
            'MIC', 'MOR', 'NAY', 'NLE', 'OAX', 'PUE', 'QUE', 'ROO', 'SIN', 'SLP', 'SON', 'TAB', 'TAM', 'TLA', 'VER',
            'YUC', 'ZAC',
        ],
        'PE' => [
            'AMA', 'ANC', 'APU', 'ARE', 'AYA', 'CAJ', 'CAL', 'CUS', 'HUC', 'HUV', 'ICA', 'JUN', 'LAL', 'LAM', 'LIM',
            'LMA', 'LOR', 'MDD', 'MOQ', 'PAS', 'PIU', 'PUN', 'SAM', 'TAC', 'TUM', 'UCA',
        ],
        'PL' => ['02', '04', '06', '08', '10', '12', '14', '16', '18', '20', '22', '24', '26', '28', '30', '32'],
        'PT' => [
            '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13', '14', '15', '16', '17',
            '18', '20', '30',
        ],
        'PY' => ['1', '10', '11', '12', '13', '14', '15', '16', '19', '2', '3', '4', '5', '6', '7', '8', '9', 'ASU'],
        'RO' => [
            'AB', 'AG', 'AR', 'B', 'BC', 'BH', 'BN', 'BR', 'BT', 'BV', 'BZ', 'CJ', 'CL', 'CS', 'CT', 'CV', 'DB', 'DJ',
            'GJ', 'GL', 'GR', 'HD', 'HR', 'IF', 'IL', 'IS', 'MH', 'MM', 'MS', 'NT', 'OT', 'PH', 'SB', 'SJ', 'SM',
            'SV', 'TL', 'TM', 'TR', 'VL', 'VN', 'VS',
        ],
        'SE' => [
            'AB', 'AC', 'BD', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'K', 'M', 'N', 'O', 'S', 'T', 'U', 'W', 'X', 'Y',
            'Z',
        ],
        'SR' => ['BR', 'CM', 'CR', 'MA', 'NI', 'PM', 'PR', 'SA', 'SI', 'WA'],
        'UA' => [
            '05', '07', '09', '12', '14', '18', '21', '23', '26', '30', '32', '35', '40', '43', '46', '48', '51',
            '53', '56', '59', '61', '63', '65', '68', '71', '74', '77',
        ],
        'US' => [
            'AK', 'AL', 'AR', 'AS', 'AZ', 'CA', 'CO', 'CT', 'DC', 'DE', 'FL', 'GA', 'GU', 'HI', 'IA', 'ID', 'IL',
            'IN', 'KS', 'KY', 'LA', 'MA', 'MD', 'ME', 'MI', 'MN', 'MO', 'MP', 'MS', 'MT', 'NC', 'ND', 'NE', 'NH',
            'NJ', 'NM', 'NV', 'NY', 'OH', 'OK', 'OR', 'PA', 'PR', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VA', 'VI',
            'VT', 'WA', 'WI', 'WV', 'WY',
        ],
        'UY' => [
            'AR', 'CA', 'CL', 'CO', 'DU', 'FD', 'FS', 'LA', 'MA', 'MO', 'PA', 'RN', 'RO', 'RV', 'SA', 'SJ', 'SO',
            'TA', 'TT',
        ],
        'VE' => [
            'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'R', 'S', 'T', 'U', 'V',
            'W', 'X', 'Y', 'Z',
        ],
    ];

    /**
     * ISO suffix to legacy code, including the original spelling from the Directory data patches.
     */
    private const LEGACY_CODES = [
        'AT' => [
            '1' => 'BL', '2' => 'KN', '3' => 'NO', '4' => 'OO', '5' => 'SB', '6' => 'ST', '7' => 'TI',
            '8' => 'VB', '9' => 'WI',
        ],
        'CO' => ['HUI' => 'CO-HUL'],
        'CR' => ['A' => 'CR-AL', 'C' => 'CR-CA', 'G' => 'CR-GU', 'H' => 'CR-HE', 'L' => 'CR-LI', 'P' => 'CR-PU'],
        'DE' => [
            'BB' => 'BRG', 'BE' => 'BER', 'BW' => 'BAW', 'BY' => 'BAY', 'HB' => 'BRE', 'HE' => 'HES',
            'HH' => 'HAM', 'MV' => 'MEC', 'NI' => 'NDS', 'NW' => 'NRW', 'RP' => 'RHE', 'SH' => 'SCN', 'SL' => 'SAR',
            'SN' => 'SAS', 'ST' => 'SAC', 'TH' => 'THE',
        ],
        'EE' => [
            '45' => 'EE-44', '50' => 'EE-49', '52' => 'EE-51', '56' => 'EE-57', '60' => 'EE-59', '64' => 'EE-65',
            '68' => 'EE-67', '71' => 'EE-70', '79' => 'EE-78', '81' => 'EE-82', '87' => 'EE-86',
        ],
        // Follow the IDs preserved by UpdateRegionCodesForSpainV1. The Madrid province (M) was added
        // separately from the community (MD). The original A Coruña code contains a Cyrillic с.
        'ES' => [
            'A' => 'Alicante', 'AB' => 'Albacete', 'AL' => 'Almeria', 'AV' => 'Avila', 'B' => 'Barcelona',
            'BA' => 'Badajoz', 'BU' => 'Burgos', 'C' => "A Coru\u{0441}a", 'CA' => 'Cadiz',
            'CC' => 'Caceres', 'CE' => 'Ceuta', 'CO' => 'Cordoba', 'CR' => 'Ciudad Real', 'CS' => 'Castellon',
            'CU' => 'Cuenca', 'GC' => 'Las Palmas', 'GI' => 'Girona', 'GR' => 'Granada', 'GU' => 'Guadalajara',
            'H' => 'Huelva', 'HU' => 'Huesca', 'J' => 'Jaen', 'L' => 'Lleida', 'LE' => 'Leon', 'LO' => 'La Rioja',
            'LU' => 'Lugo', 'MD' => 'Madrid', 'MA' => 'Malaga', 'ML' => 'Melilla', 'MU' => 'Murcia', 'NA' => 'Navarra',
            'AS' => 'Asturias', 'OR' => 'Ourense', 'P' => 'Palencia', 'IB' => 'Baleares', 'PO' => 'Pontevedra',
            'CB' => 'Cantabria', 'SA' => 'Salamanca', 'SE' => 'Sevilla', 'SG' => 'Segovia', 'SO' => 'Soria',
            'SS' => 'Guipuzcoa', 'T' => 'Tarragona', 'TE' => 'Teruel', 'TF' => 'Santa Cruz de Tenerife',
            'TO' => 'Toledo', 'VC' => 'Valencia', 'VA' => 'Valladolid', 'VI' => 'Alava', 'Z' => 'Zaragoza',
            'ZA' => 'Zamora',
        ],
        'FI' => [
            '01' => 'Ahvenanmaa', '02' => 'Etelä-Karjala', '03' => 'Etelä-Pohjanmaa', '04' => 'Etelä-Savo',
            '05' => 'Kainuu', '06' => 'Kanta-Häme', '07' => 'Keski-Pohjanmaa', '08' => 'Keski-Suomi',
            '09' => 'Kymenlaakso', '10' => 'Lappi', '11' => 'Pirkanmaa', '12' => 'Pohjanmaa',
            '13' => 'Pohjois-Karjala', '14' => 'Pohjois-Pohjanmaa', '15' => 'Pohjois-Savo', '16' => 'Päijät-Häme',
            '17' => 'Satakunta', '18' => 'Uusimaa', '19' => 'Varsinais-Suomi',
        ],
        'FR' => [
            '01' => '1', '02' => '2', '03' => '3', '04' => '4', '05' => '5', '06' => '6', '07' => '7',
            '08' => '8', '09' => '9', '75C' => '75',
        ],
        // UpdateRegionCodesForIndiaV1 changed DN to DH and kept DD as a separate destination.
        'IN' => ['CG' => 'CT', 'DH' => 'DN', 'OD' => 'OR', 'TS' => 'TG', 'UK' => 'UT'],
        'IS' => [
            '1' => 'IS-01', '2' => 'IS-02', '3' => 'IS-03', '4' => 'IS-04', '5' => 'IS-05', '6' => 'IS-06',
            '7' => 'IS-07', '8' => 'IS-08',
        ],
        // Retired Latvian municipalities without a direct match keep their existing codes.
        'LV' => [
            '002' => 'LV-AI', '007' => 'LV-AL', '011' => 'Ādažu novads', '015' => 'LV-BL', '016' => 'LV-BU',
            '022' => 'LV-CE', '026' => 'LV-DO', '033' => 'LV-GU', '041' => 'LV-JL', '042' => 'LV-JK',
            '047' => 'LV-KR', '050' => 'LV-KU', '052' => 'Ķekavas novads', '054' => 'LV-LM', '056' => 'Līvānu novads',
            '058' => 'LV-LU', '059' => 'LV-MA', '062' => 'Mārupes novads', '067' => 'LV-OG',
            '068' => 'Olaines novads', '073' => 'LV-PR', '077' => 'LV-RE', '080' => 'Ropažu novads',
            '087' => 'Salaspils novads', '088' => 'LV-SA', '089' => 'Saulkrastu novads', '091' => 'Siguldas novads',
            '094' => 'Smiltenes novads', '097' => 'LV-TA', '099' => 'LV-TU', '101' => 'LV-VK',
            '102' => 'Varakļānu novads', '106' => 'LV-VE', '113' => 'LV-VM',
        ],
    ];

    /**
     * Return the country-specific ISO suffix, preserving leading zeros, or null for unknown mappings.
     *
     * @param string $countryId
     * @param string $code
     * @return string|null
     */
    public function getSuffix(string $countryId, string $code): ?string
    {
        $legacy = self::LEGACY_CODES[$countryId] ?? [];
        $suffix = str_starts_with($code, $countryId . '-') ? substr($code, 3) : $code;
        if (isset($legacy[$suffix]) || in_array($suffix, self::SUFFIXES[$countryId] ?? [], true)) {
            return $suffix;
        }

        $key = array_search($code, $legacy, true);
        return $key === false ? null : (string)$key;
    }

    /**
     * Return the supplied code first, followed by its distinct country-specific aliases.
     *
     * @param string $countryId
     * @param string $code
     * @return string[]
     */
    public function getCandidates(string $countryId, string $code): array
    {
        $suffix = $this->getSuffix($countryId, $code);
        if ($suffix === null) {
            return [$code];
        }

        $legacy = self::LEGACY_CODES[$countryId][$suffix] ?? $suffix;
        return array_values(array_unique([$code, $legacy, $suffix, $countryId . '-' . $suffix]));
    }

    /**
     * Return ISO suffixes keyed by region ID, leaving out ambiguous or unknown mappings.
     *
     * @param string $countryId
     * @param array $codes Stored codes keyed by region ID for one country
     * @return string[]
     */
    public function getUniqueSuffixes(string $countryId, array $codes): array
    {
        $suffixes = [];
        foreach ($codes as $id => $code) {
            $suffix = $this->getSuffix($countryId, (string)$code);
            if ($suffix !== null) {
                $suffixes[$id] = $suffix;
            }
        }

        $counts = array_count_values($suffixes);
        return array_filter($suffixes, static fn (string $suffix): bool => $counts[$suffix] === 1);
    }

    /**
     * Index unambiguous aliases for cached import lookups. Preserve all exact matches in the original cache.
     *
     * @param string $countryId
     * @param array $codes Stored codes keyed by region ID for one country
     * @return array Region IDs keyed by alternate code
     */
    public function getAliases(string $countryId, array $codes): array
    {
        $aliases = [];
        foreach ($this->getUniqueSuffixes($countryId, $codes) as $id => $suffix) {
            foreach ($this->getCandidates($countryId, $suffix) as $candidate) {
                if ($candidate !== $codes[$id]) {
                    $aliases[$candidate] = $id;
                }
            }
        }
        return $aliases;
    }
}
