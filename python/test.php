<?php
use Ratp\Api;
use Ratp\Reseau;
use Ratp\Line;
use Ratp\Station;
use Ratp\Stations;

try {
    // Création du réseau "metro"
    $reseau = new Reseau();
    $reseau->setCode('metro');

    // Création de la ligne "8"
    $line = new Line();
    $line->setReseau($reseau);
    $line->setCode('8');

    // Création de la station (en utilisant la ligne 8)
    $station = new Station();
    $station->setLine($line);

    // Création de l'objet Stations pour récupérer les stations de cette ligne
    $stations = new Stations($station);

    // Création de l'objet API
    $api = new Api();

    // Récupérer la réponse de l'API
    $response = $api->getStations($stations);

    // Vérification de la réponse
    if ($response && $response->getReturn()) {
        $return = $response->getReturn();

        // Vérification si les stations existent dans la réponse
        if ($return->getStations()) {
            foreach ($return->getStations() as $station) {
                /** @var \Ratp\Station $station */
                echo $station->getName() . "\n";
            }
        } else {
            echo "Aucune station trouvée pour la ligne 8.\n";
        }
    } else {
        echo "Erreur dans la récupération des stations.\n";
    }
} catch (\Exception $e) {
    echo 'Une erreur est survenue : ' . $e->getMessage() . "\n";
}
?>
