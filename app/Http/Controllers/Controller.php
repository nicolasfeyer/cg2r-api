<?php

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    description: "A read-only REST API providing historical electoral data for the canton of Fribourg (Switzerland). Covers legislative (Grand Conseil) and executive (Conseil d'État) elections, seat allocations via Hare and Hagenbach-Bischoff methods, panachage details, and candidate career tracking.",
    title: 'Elections API',
    license: new OA\License(
        name: 'CC-BY-NC-4.0',
        url: 'https://creativecommons.org/licenses/by-nc/4.0/'
    )
)]
#[OA\Server(url: '/api', description: 'API Server')]
#[OA\Tag(name: 'Parties', description: 'Party reference data with historical names and colors')]
#[OA\Tag(name: 'Elections', description: 'Election metadata and year listings')]
#[OA\Tag(name: 'Results', description: 'Seat allocations and detailed ballot results')]
#[OA\Tag(name: 'Analysis', description: 'Statistical analyses: panachage, trade balance, temporal evolution')]
#[OA\Tag(name: 'Candidacies', description: 'Candidate scatter plots and search')]
#[OA\Tag(name: 'People', description: 'Individual candidate career tracking')]
abstract class Controller
{
    //
}
