export default function materialTree() {
    const nodes = new Map();

    return {
        branchIds: new Set(),
        openBranches: new Set(),
        visibleNodes: new Set(),
        matchingPaths: new Set(),
        highlights: new Map(),
        searching: false,

        init() {
            for (const row of this.$el.querySelectorAll('[data-material-id]')) {
                const { materialId, materialParent, materialName, materialOpen } = row.dataset;
                nodes.set(materialId, { parent: materialParent, name: materialName });
                if (materialParent !== '') this.branchIds.add(materialParent);
                if (materialOpen === 'true') this.openBranches.add(materialId);
            }
            this.filter(this.$el.querySelector('[name="search"]').value);
        },

        filter(value) {
            const term = value.trim();
            const visible = new Set();
            const paths = new Set();
            const highlights = new Map();

            if (term !== '') {
                const escaped = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                const pattern = new RegExp(`(${escaped})`, 'iu');
                for (const [id, node] of nodes) {
                    const parts = node.name.split(pattern);
                    if (parts.length === 1) continue;

                    highlights.set(id, parts.map((text, index) => ({ text, match: index % 2 === 1 })));
                    visible.add(id);
                    for (let parent = node.parent; nodes.has(parent) && !paths.has(parent); parent = nodes.get(parent).parent) {
                        paths.add(parent);
                        visible.add(parent);
                    }
                }
            }

            this.visibleNodes = visible;
            this.matchingPaths = paths;
            this.highlights = highlights;
            this.searching = term !== '';
        },

        clearSearch() {
            this.$refs.search.value = '';
            this.filter('');
            this.$refs.search.focus();
        },

        isVisible(id) {
            return !this.searching || this.visibleNodes.has(id);
        },

        isOpen(id) {
            return (this.searching ? this.matchingPaths : this.openBranches).has(id);
        },

        expandAll() {
            if (!this.searching) this.openBranches = new Set(this.branchIds);
        },

        collapseAll() {
            if (!this.searching) this.openBranches.clear();
        },

        toggleBranch(id) {
            if (this.searching) return;

            if (this.openBranches.has(id)) {
                this.openBranches.delete(id);
            } else {
                this.openBranches.add(id);
            }
        },
    };
}
