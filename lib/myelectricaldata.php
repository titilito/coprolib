<?php
// lib/myelectricaldata.php — client minimal pour l'API myelectricaldata.fr
// (gateway communautaire vers Enedis Data Connect, cf. https://www.myelectricaldata.fr)

class MyElectricalDataException extends Exception
{
    /** Erreur réseau (code 0) ou 5xx / 429 : vaut la peine de réessayer. */
    public function isTransient(): bool
    {
        $c = $this->getCode();
        return $c === 0 || $c === 429 || $c >= 500;
    }
}

class MyElectricalDataClient
{
    private const BASE_URL = 'https://www.myelectricaldata.fr';

    public function __construct(private string $prm, private string $token)
    {
    }

    /**
     * Consommation quotidienne sur [start, end] (inclus, format Y-m-d).
     * Retourne ['YYYY-MM-DD' => wh, ...].
     */
    public function dailyConsumption(string $start, string $end): array
    {
        // L'API exclut la date de fin, et répond HTTP 500 si start == end.
        $endExclusive = (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d');
        $path = sprintf('/daily_consumption/%s/start/%s/end/%s', rawurlencode($this->prm), $start, $endExclusive);
        $json = $this->request($path);

        $out = [];
        foreach ($json['meter_reading']['interval_reading'] ?? [] as $row) {
            if (!isset($row['date'])) continue;
            $out[$row['date']] = (float)($row['value'] ?? 0);
        }
        return $out;
    }

    private function request(string $path): array
    {
        $ch = curl_init(self::BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Authorization: ' . $this->token],
            CURLOPT_TIMEOUT        => 20,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new MyElectricalDataException("Erreur réseau myelectricaldata: $err", 0);
        }
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($body, true);
        if ($status !== 200) {
            $detail = is_array($data) && isset($data['detail'])
                ? (is_string($data['detail']) ? $data['detail'] : json_encode($data['detail']))
                : $body;
            throw new MyElectricalDataException("myelectricaldata a répondu HTTP $status: $detail", $status);
        }
        if (!is_array($data)) {
            throw new MyElectricalDataException('Réponse myelectricaldata illisible.');
        }
        return $data;
    }
}
