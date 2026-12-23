<?php

namespace Modules\Agent\Tools;

use RuntimeException;

/** Alat tidak bisa menjawab (tidak ditemukan, di luar hak, isian kurang). Pesannya disampaikan ke agen. */
class ToolError extends RuntimeException {}
