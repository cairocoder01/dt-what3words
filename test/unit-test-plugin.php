<?php

class PluginTest extends TestCase
{
    public function test_plugin_installed() {
        activate_plugin( 'dt-what3words/dt-what3words.php' );

        $this->assertContains(
            'dt-what3words/dt-what3words.php',
            get_option( 'active_plugins' )
        );
    }
}
