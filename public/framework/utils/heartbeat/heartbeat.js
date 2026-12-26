OG.Heartbeat = class {
  static SCHEDULE = [[60, 5], [120, 10], [240, 20], [600, 25], [Infinity, 60]];

  constructor({ schedule, alive, tasks } = {}) {
    this.schedule = Array.isArray(schedule) && schedule.length ? schedule : OG.Heartbeat.SCHEDULE;
    this.alive = typeof alive === 'function' ? alive : () => true;
    this.tasks = new Set(tasks || []);
    this.timer = null;
    this.start = Date.now();
    this.stopped = false;
    this._onVisible = () => {
      if (document.hidden || this.stopped) return;
      if (!this.alive()) return this.stop();
      this.beat();
      this.restart();
    };
    document.addEventListener('visibilitychange', this._onVisible);
    this.restart();
  }

  add(fn) { if (typeof fn === 'function') this.tasks.add(fn); return this; }
  remove(fn) { this.tasks.delete(fn); return this; }

  beat() {
    this.tasks.forEach((fn) => {
      try { fn(); } catch (e) { console.error('[OG] heartbeat', e); }
    });
  }

  restart() {
    if (this.stopped) return;
    clearTimeout(this.timer);
    this.start = Date.now();
    this._schedule();
  }

  stop() {
    this.stopped = true;
    clearTimeout(this.timer);
    document.removeEventListener('visibilitychange', this._onVisible);
  }

  _every() {
    const s = (Date.now() - this.start) / 1000;
    const row = this.schedule.find(([until]) => s < until) || this.schedule[this.schedule.length - 1];
    return row[1] * 1000;
  }

  _schedule() {
    this.timer = setTimeout(() => {
      if (this.stopped) return;
      if (!this.alive()) return this.stop();
      if (!document.hidden) this.beat();
      this._schedule();
    }, this._every());
  }
};
