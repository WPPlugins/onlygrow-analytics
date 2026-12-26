<?php

defined('ABSPATH') || exit;

interface OgAware {
  public function setOg(Og $og): void;
}

trait OgAwareTrait {

  protected Og $og;

  public function setOg(Og $og): void {
    $this->og = $og;
  }
}

interface OgMiddleware {
  public function handle(OgRequest $req, string ...$params): ?OgResponse;
}

