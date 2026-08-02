<?php

namespace Tests\Support {
    /**
     * Test seam that makes MockShippingProvider's randomness and sleeps deterministic.
     */
    class MockShippingRandomness
    {
        /**
         * Forced value returned by the provider's random roll, or null for real randomness.
         */
        public static ?int $roll = null;

        /**
         * Total seconds the provider attempted to sleep.
         */
        public static int $sleptSeconds = 0;

        public static function reset(): void
        {
            static::$roll = null;
            static::$sleptSeconds = 0;
        }
    }
}

namespace App\Services {
    use Tests\Support\MockShippingRandomness;

    /**
     * Namespaced override of random_int() resolved before the global function
     * inside App\Services, allowing tests to pin the provider's outcome.
     */
    function random_int(int $min, int $max): int
    {
        return MockShippingRandomness::$roll ?? \random_int($min, $max);
    }

    /**
     * Namespaced override of sleep() that records the delay instead of blocking.
     */
    function sleep(int $seconds): int
    {
        MockShippingRandomness::$sleptSeconds += $seconds;

        return 0;
    }
}
