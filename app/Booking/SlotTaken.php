<?php

namespace App\Booking;

use RuntimeException;

/** Someone else booked the same time first (database overlap constraint). */
final class SlotTaken extends RuntimeException {}
