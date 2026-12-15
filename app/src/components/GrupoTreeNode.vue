<template>
  <div class="tree-node-wrap" :class="{ 'is-root': depth === 0 }" :style="{ marginLeft: depth > 0 ? '20px' : '0' }">
    <div class="tree-node-card" :class="{ 'is-child': depth > 0 }">
      <div class="tree-node-header">
        <div class="tree-node-title-row">
          <button
            type="button"
            class="tree-toggle-btn"
            @click="expanded = !expanded"
            :aria-expanded="expanded"
            :title="expanded ? 'Contraer nodo' : 'Expandir nodo'"
          >
            {{ expanded ? '▼' : '▶' }}
          </button>
          <div>
            <div class="tree-node-name-line">
              <strong class="tree-node-name">{{ node.nombre }}</strong>
              <span class="badge badge-primary font-mono">#{{ node.idGrupoPermiso }}</span>
              <span class="tree-meta-pill">{{ node.totalUsuarios || 0 }} miembro(s)</span>
              <span class="tree-meta-pill effective">
                {{ (node.codigosEfectivos || node.permisos || []).length }} efectivos
              </span>
            </div>
            <p v-if="node.descripcion" class="tree-node-desc">{{ node.descripcion }}</p>
          </div>
        </div>
        <div class="btn-group-sm">
          <button type="button" class="btn btn-xs btn-secondary" @click="$emit('edit', node)">
            Editar
          </button>
          <button type="button" class="btn btn-xs btn-danger-outline" @click="$emit('delete', node)">
            Eliminar
          </button>
        </div>
      </div>

      <div v-if="expanded" class="tree-node-body">
        <div v-if="node.permisos && node.permisos.length" class="tree-leaves">
          <span class="tree-leaves-label">Permisos hoja directos:</span>
          <span v-for="p in node.permisos" :key="p.idPermiso" class="tag-chip font-mono">
            {{ p.codigoAccion }}
          </span>
        </div>
        <p v-else class="text-xs text-muted" style="margin: 4px 0 0;">
          Sin permisos directos asignados.
        </p>

        <div v-if="node.children && node.children.length" class="tree-children">
          <div class="tree-children-label">
            Subgrupos compuestos que heredan de "{{ node.nombre }}" ({{ node.children.length }}):
          </div>
          <GrupoTreeNode
            v-for="child in node.children"
            :key="child.idGrupoPermiso"
            :node="child"
            :depth="depth + 1"
            @edit="$emit('edit', $event)"
            @delete="$emit('delete', $event)"
          />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'

defineOptions({ name: 'GrupoTreeNode' })

defineProps({
  node: {
    type: Object,
    required: true
  },
  depth: {
    type: Number,
    default: 0
  }
})

defineEmits(['edit', 'delete'])

const expanded = ref(true)
</script>

<style scoped>
.tree-node-wrap {
  margin-top: 8px;
}

.tree-node-card {
  background: var(--bg-card);
  border: 1px solid var(--border-light);
  border-left: 3px solid var(--primary);
  border-radius: var(--radius-sm);
  padding: 10px 12px;
}

.tree-node-card.is-child {
  background: var(--bg-subtle);
  border-left-color: var(--teal);
}

.tree-node-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  flex-wrap: wrap;
}

.tree-node-title-row {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  flex: 1;
  min-width: 220px;
}

.tree-toggle-btn {
  width: 24px;
  height: 24px;
  border-radius: var(--radius-xs);
  border: 1px solid var(--border-light);
  background: var(--bg-subtle);
  color: var(--text-primary);
  font-size: 0.7rem;
  cursor: pointer;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.tree-toggle-btn:hover {
  border-color: var(--primary);
  color: var(--primary);
}

.tree-node-name-line {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}

.tree-node-name {
  color: var(--text-strong);
  font-size: 0.92rem;
}

.tree-node-desc {
  margin: 3px 0 0;
  font-size: 0.76rem;
  color: var(--text-muted);
}

.tree-meta-pill {
  font-size: 0.7rem;
  font-weight: 600;
  padding: 2px 7px;
  border-radius: var(--radius-full);
  background: var(--bg-subtle);
  color: var(--text-secondary);
  border: 1px solid var(--border-light);
}

.tree-meta-pill.effective {
  background: var(--primary-ghost);
  color: var(--primary);
  border-color: transparent;
}

.tree-node-body {
  margin-top: 8px;
  padding-left: 32px;
}

.tree-leaves {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
}

.tree-leaves-label {
  font-size: 0.73rem;
  font-weight: 600;
  color: var(--text-secondary);
  margin-right: 4px;
}

.tree-children {
  margin-top: 10px;
  padding-top: 8px;
  border-top: 1px dashed var(--border-light);
}

.tree-children-label {
  font-size: 0.73rem;
  font-weight: 600;
  color: var(--text-muted);
  margin-bottom: 4px;
}

.btn-group-sm {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.btn-xs {
  padding: 4px 8px;
  font-size: 0.74rem;
  border-radius: var(--radius-xs);
  font-weight: 600;
  cursor: pointer;
  border: 1px solid transparent;
}

@media (max-width: 767px) {
  .tree-node-wrap:not(.is-root) {
    margin-left: 8px !important;
  }

  .tree-node-title-row {
    min-width: 0;
  }

  .tree-node-body {
    padding-left: 8px;
  }

  .tree-leaves .tag-chip {
    white-space: normal;
    word-break: break-word;
  }
}
</style>
