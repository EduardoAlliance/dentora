<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Setting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Setting\UpdateClinicSettingRequest;
use App\Http\Resources\ClinicSettingResource;
use App\Models\ClinicSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Configuración del consultorio (singleton por tenant): datos que se
 * imprimen en la factura informativa + logo almacenado en el disk `r2`.
 */
class SettingController extends Controller
{
    public function show(): ClinicSettingResource
    {
        return ClinicSettingResource::make(ClinicSetting::current());
    }

    public function update(UpdateClinicSettingRequest $request): ClinicSettingResource
    {
        $settings = ClinicSetting::current();
        $settings->update($request->validated());

        return ClinicSettingResource::make($settings->refresh());
    }

    public function uploadLogo(Request $request): ClinicSettingResource
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
        ]);

        try {
            $path = $request->file('logo')?->store('logos', 'r2');
        } catch (\Throwable $e) {
            Log::error('Logo upload a R2 falló', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'bucket' => config('filesystems.disks.r2.bucket'),
                'endpoint' => config('filesystems.disks.r2.endpoint'),
            ]);

            throw ValidationException::withMessages([
                'logo' => 'No se pudo subir el logo al almacenamiento.',
            ]);
        }

        if ($path === null || $path === false) {
            Log::error('Logo upload: store() no devolvió ruta (sin excepción).');

            throw ValidationException::withMessages([
                'logo' => 'No se pudo subir el logo al almacenamiento.',
            ]);
        }

        $settings = ClinicSetting::current();

        if ($settings->logo_path) {
            Storage::disk('r2')->delete($settings->logo_path);
        }

        $settings->update(['logo_path' => $path]);

        return ClinicSettingResource::make($settings->refresh());
    }

    public function destroyLogo(): JsonResponse
    {
        $settings = ClinicSetting::current();

        if ($settings->logo_path) {
            Storage::disk('r2')->delete($settings->logo_path);
            $settings->update(['logo_path' => null]);
        }

        return response()->json(['message' => 'Logo eliminado.']);
    }
}
