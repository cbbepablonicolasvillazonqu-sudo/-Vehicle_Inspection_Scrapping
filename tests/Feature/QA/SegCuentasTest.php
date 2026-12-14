<?php

namespace Tests\Feature\QA;

use App\Livewire\Admin\GestionUsuarios;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QA de seguridad (agente A): cuentas, contraseñas, perfil, login y registro.
 */
#[Group('qa')]
class SegCuentasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesYPermisosSeeder::class);
    }

    private function usuarioConRol(string $rol): User
    {
        return User::factory()->create()->assignRole($rol);
    }

    /* ------------------------------------------------------------------ */
    /* Cobertura (pasan hoy)                                              */
    /* ------------------------------------------------------------------ */

    /** El registro público sigue apagado: ni la pantalla ni el envío existen. */
    #[Group('qa-cobertura')]
    public function test_el_registro_publico_sigue_apagado(): void
    {
        $this->assertSame(404, $this->get('/register')->getStatusCode());

        $respuesta = $this->post('/register', [
            'name' => 'Intruso', 'email' => 'intruso@example.test',
            'password' => 'password-largo-123', 'password_confirmation' => 'password-largo-123',
        ]);

        $this->assertContains($respuesta->getStatusCode(), [404, 405]);
        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.test']);
        $this->assertGuest();
    }

    /** Desde /perfil nadie se sube de rol ni cambia campos que el formulario no tiene. */
    #[Group('qa-cobertura')]
    public function test_el_perfil_no_deja_cambiar_el_rol_ni_otros_campos(): void
    {
        $vendedor = $this->usuarioConRol('vendedor');
        $hash = $vendedor->password;

        $this->actingAs($vendedor)->patch('/perfil', [
            'name' => 'Nuevo nombre',
            'email' => 'nuevo@example.test',
            'role' => 'admin',
            'roles' => ['admin'],
            'password' => 'otra-clave-123',
            'telefono' => '555',
            'is_admin' => 1,
            'id' => 9999,
        ])->assertRedirect();

        $vendedor->refresh();

        $this->assertSame('Nuevo nombre', $vendedor->name);
        $this->assertSame(['vendedor'], $vendedor->getRoleNames()->all());
        $this->assertSame($hash, $vendedor->password);
        $this->assertNull($vendedor->telefono);
        $this->assertDatabaseMissing('users', ['id' => 9999]);
    }

    /** Una contraseña distinta de la actual no cambia sin la actual; y el rol que se manda a mano en la gestión tiene que existir. */
    #[Group('qa-cobertura')]
    public function test_la_clave_pide_la_actual_y_los_roles_inventados_se_rechazan(): void
    {
        $vendedor = $this->usuarioConRol('vendedor');

        $this->actingAs($vendedor)->from('/perfil')->put('/password', [
            'current_password' => 'incorrecta',
            'password' => 'una-clave-larga-123', 'password_confirmation' => 'una-clave-larga-123',
        ])->assertSessionHasErrorsIn('updatePassword', 'current_password');

        Livewire::actingAs($this->usuarioConRol('admin'))->test(GestionUsuarios::class)
            ->call('crear')
            ->set('name', 'Falso')->set('email', 'falso@example.test')->set('password', 'una-clave-larga-123')
            ->set('rol', 'superadmin')
            ->call('guardar')
            ->assertHasErrors(['rol']);

        $this->assertDatabaseMissing('users', ['email' => 'falso@example.test']);
    }

    /**
     * El bloqueo por correo (10 fallos) no se evita cambiando mayúsculas ni la
     * IP en cada intento. Completa LimiteLoginTest, que solo varía la IP.
     */
    #[Group('qa-cobertura')]
    public function test_el_bloqueo_por_correo_no_se_evita_con_mayusculas_ni_otra_ip(): void
    {
        $usuario = User::factory()->create(['email' => 'victima@example.test']);
        $variantes = ['victima@example.test', 'VICTIMA@example.test', 'Victima@Example.test', 'victima@EXAMPLE.TEST'];

        for ($i = 1; $i <= 10; $i++) {
            $this->withHeaders(['X-Forwarded-For' => "203.0.113.{$i}"])
                ->post('/login', ['email' => $variantes[$i % 4], 'password' => 'mala-'.$i]);
        }

        // Con la clave correcta y otra IP: sigue bloqueado.
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.77'])
            ->post('/login', ['email' => 'VICTIMA@example.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNotNull($usuario->fresh());
    }

    /** /idioma/{locale} solo guarda idiomas conocidos; un valor raro cae en el idioma por defecto. */
    #[Group('qa-cobertura')]
    public function test_el_cambio_de_idioma_solo_guarda_idiomas_soportados(): void
    {
        foreach (['zz', '../../etc/passwd', '<script>', str_repeat('a', 500)] as $valor) {
            $this->get('/idioma/'.rawurlencode($valor));
            $this->assertContains(session('locale'), ['es', 'en'], $valor);
        }

        $this->get('/idioma/en');
        $this->assertSame('en', session('locale'));
    }

    /* ------------------------------------------------------------------ */
    /* Bugs (fallan hoy)                                                  */
    /* ------------------------------------------------------------------ */

    /**
     * SEG-02: /perfil deja borrar la propia cuenta sin mirar si es el último
     * Admin. GestionUsuarios sí lo impide ("No puedes eliminar al último
     * administrador"), pero el controlador de Breeze no: el sistema se queda
     * sin nadie que gestione usuarios ni vea ganancias (solo se arregla por
     * consola con forte:crear-admin).
     */
    #[Group('qa-cobertura')]
    public function test_el_ultimo_admin_no_puede_borrar_su_propia_cuenta_desde_el_perfil(): void
    {
        $admin = $this->usuarioConRol('admin');
        $this->assertSame(1, User::role('admin')->count());

        $this->actingAs($admin)->delete('/perfil', ['password' => 'password']);

        $this->assertSame(
            1,
            User::role('admin')->count(),
            'Esperado: rechazar el borrado del último administrador (como hace GestionUsuarios). Obtenido: la cuenta se borró y el sistema quedó sin administradores.',
        );
    }

    /**
     * SEG-08: la contraseña solo exige 8 caracteres (Password::defaults() sin
     * configurar, y 'min:8' en GestionUsuarios). El informe de octubre pidió
     * unificar con una regla más larga (mínimo 12, letras y números).
     */
    #[Group('qa-cobertura')]
    public function test_una_clave_de_8_digitos_se_rechaza_en_el_alta_la_edicion_y_el_perfil(): void
    {
        $admin = $this->usuarioConRol('admin');
        $aceptada = [];

        // Alta de usuario.
        Livewire::actingAs($admin)->test(GestionUsuarios::class)
            ->call('crear')
            ->set('name', 'Nuevo')->set('email', 'nuevo@example.test')->set('password', '12345678')->set('rol', 'vendedor')
            ->call('guardar');

        if (User::where('email', 'nuevo@example.test')->exists()) {
            $aceptada[] = 'alta (GestionUsuarios)';
        }

        // Edición de un usuario existente.
        $otro = $this->usuarioConRol('vendedor');
        $hashAntes = $otro->password;
        Livewire::actingAs($admin)->test(GestionUsuarios::class)
            ->call('editar', $otro->id)->set('password', '12345678')->call('guardar');

        if ($otro->fresh()->password !== $hashAntes) {
            $aceptada[] = 'edición (GestionUsuarios)';
        }

        // Cambio desde el perfil.
        $propio = $this->usuarioConRol('mecanico');
        $this->actingAs($propio)->from('/perfil')->put('/password', [
            'current_password' => 'password', 'password' => '12345678', 'password_confirmation' => '12345678',
        ]);

        if (password_verify('12345678', $propio->fresh()->password)) {
            $aceptada[] = 'perfil (PasswordController)';
        }

        $this->assertSame(
            [],
            $aceptada,
            'Esperado: rechazar «12345678» (mínimo 12 con letras y números). Obtenido: aceptada en '.implode(', ', $aceptada),
        );
    }

    /**
     * SEG-01: el enlace de restablecimiento se arma con la URL de la petición,
     * y laravel/framework 12.69.3 acepta un X-Forwarded-Prefix que no es una
     * ruta (con trustProxies(at: '*')). Quien conozca el correo de una cuenta
     * puede pedirle el correo de restablecimiento con la cabecera puesta, y el
     * enlace que recibe la víctima lleva su token a otro dominio. Hoy el
     * restablecimiento por correo está apagado en producción (sin SMTP), pero
     * se enciende solo al configurar un MAIL_MAILER real.
     */
    #[Group('qa-cobertura')]
    public function test_el_enlace_de_restablecer_clave_no_cambia_de_dominio_con_x_forwarded_prefix(): void
    {
        Notification::fake();
        $usuario = User::factory()->create();

        $this->withHeaders(['X-Forwarded-Prefix' => '@evil.example'])
            ->post('/forgot-password', ['email' => $usuario->email]);

        $enlace = '';
        Notification::assertSentTo($usuario, ResetPassword::class, function (ResetPassword $notificacion) use ($usuario, &$enlace) {
            $enlace = $notificacion->toMail($usuario)->actionUrl;

            return true;
        });

        $this->assertFalse(
            str_contains($enlace, 'evil.example'),
            "Esperado: un enlace hacia el dominio de la app. Obtenido: {$enlace}",
        );
    }
}
