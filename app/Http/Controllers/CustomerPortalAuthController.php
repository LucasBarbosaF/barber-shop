<?php

namespace App\Http\Controllers;

use App\Application\Portal\Services\CustomerOtpService;
use App\Application\Portal\Services\CustomerPortalService;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerPortalAuthController extends Controller
{
    /**
     * Primeiro fator: localiza o telefone e, se o OTP estiver desligado,
     * autentica o cliente que existe naquela barbearia.
     *
     * Número sem cadastro não é mais silencioso: quem chega aqui é apontado
     * para o passo de registro (`registration_required`), que cria o cliente
     * e segue direto para o primeiro agendamento. Só quem tem cadastro — e
     * OTP ligado — recebe o código, então a resposta continua genérica para
     * os dois casos de número existente.
     */
    public function requestCode(
        Request $request,
        CustomerPortalService $portal,
        CustomerOtpService $otp,
    ): JsonResponse|RedirectResponse {
        $tenant = $this->tenant($request);

        $attributes = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ]);

        $phone = $portal->normalizePhone($attributes['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Informe um celular com DDD válido.',
            ]);
        }

        $customer = $portal->findCustomerByPhone($phone);
        $otpEnabled = $otp->enabled($tenant);

        if ($customer !== null && $otpEnabled) {
            $otp->request($tenant, $customer);
            $message = 'Se este número estiver cadastrado, você receberá um código de verificação.';

            return $this->respond($request, [
                'ok' => true,
                'otp_required' => true,
                'redirect' => null,
                'message' => $message,
            ], back()->with('portal_status', $message));
        }

        if ($customer !== null && ! $otpEnabled) {
            $portal->authenticate($customer, (string) $tenant->getKey());

            return $this->respond($request, [
                'ok' => true,
                'otp_required' => false,
                'redirect' => route('portal.dashboard', $tenant->slug),
                'message' => 'Acesso liberado. Carregando seus agendamentos...',
            ], redirect()->route('portal.dashboard', $tenant->slug));
        }

        $canRegister = $tenant->portalAllowsNewCustomerRegistration();
        $message = $canRegister
            ? 'Não encontramos um cadastro para este número. Faça seu cadastro e agende.'
            : 'Não encontramos um cadastro para este número. Fale com a barbearia.';

        return $this->respond($request, [
            'ok' => true,
            'otp_required' => false,
            'registration_required' => $canRegister,
            'redirect' => null,
            'message' => $message,
        ], back()->with('portal_error', $message));
    }

    /**
     * Formulário de cadastro do primeiro agendamento.
     *
     * É a porta de quem navega sem JavaScript e de quem chega pelo convite
     * "Quero agendar": o mesmo `portal.access`, já aberto no passo de nome +
     * celular, com o POST do formulário apontando para o registro.
     */
    public function registerForm(Request $request, CustomerPortalService $portal): View|RedirectResponse
    {
        $tenant = $this->tenant($request);

        abort_unless($tenant->portalAllowsNewCustomerRegistration(), 404);

        if ($portal->isAuthenticated() && $portal->customer() !== null) {
            return redirect()->route('portal.dashboard', $tenant->slug);
        }

        return view('portal.access', [
            'tenant' => $tenant,
            'allowRegistration' => true,
            'mode' => 'register',
        ]);
    }

    /**
     * Cria o cadastro e libera o portal para o primeiro agendamento.
     *
     * Telefone já cadastrado nunca vira cliente novo (seriam duas linhas para
     * a mesma identidade): o fluxo devolve para o acesso — OTP manda código,
     * sem OTP entra direto. Com OTP ligado, o destino fica guardado na sessão
     * para levar o cliente ao agendamento assim que ele confirmar o código.
     */
    public function register(
        Request $request,
        CustomerPortalService $portal,
        CustomerOtpService $otp,
    ): JsonResponse|RedirectResponse {
        $tenant = $this->tenant($request);

        abort_unless($tenant->portalAllowsNewCustomerRegistration(), 403);

        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:32'],
        ]);

        $phone = $portal->normalizePhone($attributes['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Informe um celular com DDD válido.',
            ]);
        }

        $customer = $portal->findCustomerByPhone($phone);

        if ($customer === null) {
            $customer = Customer::query()->create([
                'name' => $attributes['name'],
                'phone' => $phone,
            ]);
        }

        $createUrl = route('portal.appointments.create', $tenant->slug);

        if ($otp->enabled($tenant)) {
            $otp->request($tenant, $customer);
            session(['portal.intended' => $createUrl]);
            $message = $customer->wasRecentlyCreated
                ? 'Cadastro criado! Enviamos um código para confirmar seu acesso.'
                : 'Este número já tem cadastro. Enviamos um código para confirmar o acesso.';

            return $this->respond($request, [
                'ok' => true,
                'otp_required' => true,
                'redirect' => null,
                'message' => $message,
            ], redirect()->route('portal.show', $tenant->slug)->with('portal_status', $message));
        }

        $portal->authenticate($customer, (string) $tenant->getKey());

        $message = $customer->wasRecentlyCreated
            ? 'Cadastro criado! Vamos ao seu primeiro agendamento.'
            : 'Este número já tem cadastro. Continue para agendar.';

        return $this->respond($request, [
            'ok' => true,
            'otp_required' => false,
            'redirect' => $createUrl,
            'message' => $message,
        ], redirect()->to($createUrl));
    }

    /**
     * Segundo fator. Com OTP desligado, o código não é exigido e a sessão já
     * foi criada no passo anterior; com OTP ligado, só autentica se o hash do
     * código bater e ainda estiver dentro da validade.
     */
    public function verifyCode(
        Request $request,
        CustomerPortalService $portal,
        CustomerOtpService $otp,
    ): JsonResponse|RedirectResponse {
        $tenant = $this->tenant($request);
        $otpEnabled = $otp->enabled($tenant);

        $rules = [
            'phone' => ['required', 'string', 'max:32'],
            'code' => [$otpEnabled ? 'required' : 'nullable', 'string', 'max:12'],
        ];
        $attributes = $request->validate($rules);
        $phone = $portal->normalizePhone($attributes['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Informe um celular com DDD válido.',
            ]);
        }

        $customer = $portal->findCustomerByPhone($phone);

        if ($customer === null) {
            throw ValidationException::withMessages([
                'code' => 'Código inválido ou expirado. Solicite um novo código.',
            ]);
        }

        if ($otpEnabled && ! $otp->verify($tenant, $phone, (string) $attributes['code'])) {
            throw ValidationException::withMessages([
                'code' => 'Código inválido ou expirado. Solicite um novo código.',
            ]);
        }

        $portal->authenticate($customer, (string) $tenant->getKey());
        $redirect = $this->intended($tenant);

        return $this->respond($request, [
            'ok' => true,
            'otp_required' => false,
            'redirect' => $redirect,
            'message' => 'Acesso liberado. Carregando seus agendamentos...',
        ], redirect()->to($redirect));
    }

    /**
     * Para onde o cliente vai depois de autenticar. Quem acabou de se
     * cadastrar tem o caminho guardado na sessão e cai direto no primeiro
     * agendamento; os demiais vão para o painel.
     */
    private function intended(Tenant $tenant): string
    {
        $intended = session()->pull('portal.intended');

        return is_string($intended) && $intended !== ''
            ? $intended
            : route('portal.dashboard', $tenant->slug);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function respond(
        Request $request,
        array $payload,
        RedirectResponse $redirect,
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return $redirect;
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('public_booking_tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
