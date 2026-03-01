<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Commande;
use App\Models\Detail;
use App\Models\Produit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Exists;
use Symfony\Component\Console\Command\Command;
use Symfony\Contracts\Service\Attribute\Required;

class CommandeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $commandes = Commande::with('client', 'details.produit')->get();
        return response()->json($commandes, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            // Validation pour un nouveau client ou client existant
            'client.id' => 'nullable|exists:clients,id', 
            'client.nomComplet' => 'required_without:client.id|string|max:200',
            'client.tel' => 'required_without:client.id|string|max:20',
            'client.adresse' => 'required_without:client.id|string|max:100',
            'client.email' => 'required_without:client.id|email|unique:clients,email',
            'client.dateNaissance' => 'required_without:client.id|date',

            // Validation des données de la commande
            'date' => 'required|date',
            'adresseLivraison' => 'required|string|max:150',
            'status' => 'nullable|string|max:150',

            // Validation des détails de la commande
            'commande_id' => 'required|array',
            'details.*.produit_id' => 'required|Exists:produits,id',
            'details.*.qte' => 'required|integer|min:1'
        ]);
        DB::beginTransaction();

        try {
            // Vérifier si l'ID du client est fourni
            if (isset($validated['client']['id'])) {
                $client = Client::find($validated['client']['id']);
            }else{
                $client = Client::create($validated['client']);
            }
            // Créer la commande
            $commande = Commande::create([
                'date' => $validated['date'],
                'adresseLivraison' => $validated['adresseLivraison'],
                'status' => $validated['status'] ?? 'en cours',
                'client_id' => $client->id,
            ]);

            // Créer les détails et mettre à jour les stocks
            foreach($validated['details'] as $detailData){
                $produit = Produit::find($detailData['produit_id']);

                if(!$produit || $produit->qteStock < $detailData['qte']){
                    // Stock insuffisant → annuler toute la transaction
                    throw new \Exception("Stock Insuffisant pour le produit {$produit->nom}");
                }

                Detail::create([
                    'commande_id' => $commande->id,
                    'produit_id' => $detailData['produit_id'],
                    'qte' => $detailData['qte'],
                ]);

                //Decremente le stock
                $produit->qteStock -= $detailData['qte'];
                $produit->save();
            }
            DB::commit();
            return response()->json($commande->load('client', 'details.produit'), 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Commande $commande)
    {
          return response()->json($commande->load('client', 'details.produit'), 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Commande $commande)
    {
        $validated = $request->validate([
        'date' => 'sometimes|date',
        'adresseLivraison' => 'sometimes|string|max:255',
        'statut' => 'sometimes|string|max:50',
    ]);

    $commande->update($validated);

    return response()->json($commande, 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Commande $commande)
    {
        $commande->delete();
        return response()->json(null, 204);
    }
}
