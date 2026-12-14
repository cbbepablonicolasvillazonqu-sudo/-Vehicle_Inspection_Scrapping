<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * La raíz es el catálogo público: responde sin sesión, sin redirigir al
     * login. Las pruebas a fondo están en CatalogoPublico*Test.
     */
    public function test_la_raiz_muestra_el_catalogo_publico(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Autos en venta');
    }
}
