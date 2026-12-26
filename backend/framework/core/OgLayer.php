<?php

defined('ABSPATH') || exit;

final class OgLayer {

  public function __construct(
    private readonly Og $og,
    private readonly string $layer,
  ) {}

  public function helper(string $name)    : object { return $this->og->make('helper', $name, $this->layer); }
  public function service(string $name)   : object { return $this->og->make('service', $name, $this->layer); }
  public function handler(string $name)   : object { return $this->og->make('handler', $name, $this->layer); }
  public function controller(string $name): object { return $this->og->make('controller', $name, $this->layer); }
  public function model(string $name)     : object { return $this->og->make('model', $name, $this->layer); }

  public function loadModel(string $name): string { return $this->og->load('model', $name, $this->layer); }
}

