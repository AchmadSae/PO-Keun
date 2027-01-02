<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Region\City;
use App\Models\Region\District;
use App\Models\Region\Province;
use App\Models\Region\Village;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reference lists, bounded by their parent, so they are not paginated. */
class RegionController extends Controller
{
    /**
     * Daftar provinsi
     *
     * @response array{data: list<array{code: string, name: string}>}
     */
    public function provinces(): JsonResponse
    {
        return $this->list(Province::query());
    }

    /**
     * Daftar kabupaten/kota satu provinsi
     *
     * @response array{data: list<array{code: string, name: string}>}
     */
    public function regencies(Request $request): JsonResponse
    {
        $request->validate(['province_id' => ['required', 'string']]);

        return $this->list(City::where('province_code', $request->province_id));
    }

    /**
     * Daftar kecamatan satu kabupaten/kota
     *
     * @response array{data: list<array{code: string, name: string}>}
     */
    public function districts(Request $request): JsonResponse
    {
        $request->validate(['regency_id' => ['required', 'string']]);

        return $this->list(District::where('city_code', $request->regency_id));
    }

    /**
     * Daftar desa/kelurahan satu kecamatan
     *
     * @response array{data: list<array{code: string, name: string}>}
     */
    public function villages(Request $request): JsonResponse
    {
        $request->validate(['district_id' => ['required', 'string']]);

        return $this->list(Village::where('district_code', $request->district_id));
    }

    private function list($query): JsonResponse
    {
        return response()->json(['data' => $query->select('code', 'name')->orderBy('name')->get()->map->only(['code', 'name'])]);
    }
}
