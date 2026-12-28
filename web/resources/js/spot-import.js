import { api } from './api.js';

const TEMPLATE = 'code,grid_row,grid_col\nA01,1,1\nA02,1,2\nA03,1,3\n';

/** CSV ile park yeri yükleme: dosya seçilince önce denetlenir, hatasızsa "İçe aktar" açılır. */
export function spotImport(lotId) {
    return {
        open: false,
        csv: '',
        busy: false,
        error: '',
        preview: null,
        problems: [],
        problemCount: 0,

        show() {
            this.reset();
            this.open = true;
        },

        reset() {
            this.csv = '';
            this.busy = false;
            this.error = '';
            this.preview = null;
            this.problems = [];
            this.problemCount = 0;
        },

        url() {
            return `/api/v1/parking-lots/${lotId}/spots/import`;
        },

        async pick(event) {
            const file = event.target.files[0];

            this.reset();

            if (!file) {
                return;
            }

            if (file.size > 500 * 1024) {
                this.error = 'Dosya çok büyük (en fazla 500 KB).';

                return;
            }

            this.csv = await file.text();

            await this.send(true);
        },

        async send(dryRun) {
            this.busy = true;
            this.error = '';
            this.problems = [];

            try {
                const res = await api('POST', this.url(), { csv: this.csv, dry_run: dryRun });

                if (dryRun) {
                    this.preview = res.data;
                } else {
                    window.location.reload();
                }
            } catch (e) {
                this.preview = null;

                if (e.data && e.data.code === 'import_invalid') {
                    this.problems = e.data.problems;
                    this.problemCount = e.data.problem_count;
                } else {
                    this.error = (e.errors && e.errors.csv && e.errors.csv[0]) || e.message;
                }
            } finally {
                this.busy = false;
            }
        },

        async run() {
            await this.send(false);
        },

        downloadTemplate() {
            const blob = new Blob(['\ufeff' + TEMPLATE], { type: 'text/csv;charset=utf-8' });
            const link = document.createElement('a');

            link.href = URL.createObjectURL(blob);
            link.download = 'park-yerleri-ornek.csv';
            link.click();

            URL.revokeObjectURL(link.href);
        },
    };
}
