---
name: "frontend-dev"
description: "前端开发规范（Vue3 + Arco Design Pro）。开发前端页面、组件、API调用、路由、权限、表单、样式时必须遵循。"
---

# 前端开发规范


## 核心目标

基于 Arco Design Pro 脚手架，统一代码风格、组件使用与目录结构，保障可维护性、性能及交互一致性，适配医疗系统等对稳定性要求高的场景，提升开发效率，降低维护成本。

## 一、技术栈规范

### 1. 核心技术

| 技术              | 版本要求      | 用途       |
| --------------- | --------- | -------- |
| Vue             | >= 3.2.0  | 前端框架     |
| TypeScript      | >= 4.8.0  | 类型系统     |
| Vite            | >= 3.2.0  | 构建工具     |
| Arco Design Vue | >= 2.44.0 | UI 组件库   |
| Pinia           | >= 2.0.0  | 状态管理     |
| Vue Router      | >= 4.0.0  | 路由管理     |
| Vue I18n        | >= 9.2.0  | 国际化      |
| Axios           | >= 0.24.0 | HTTP 请求  |
| ECharts         | >= 5.4.0  | 图表库      |
| Less            | >= 4.1.0  | CSS 预处理器 |

### 2. 环境要求

- Node.js >= 18.0.0（Node.js 14 已于 2023 年 4 月停止维护，建议使用 LTS 版本）
- 推荐使用 pnpm 或 npm 管理依赖

## 二、目录结构规范

### 1. 标准目录结构

```
src/
├── api/              # 接口请求（按模块拆分，如 user.ts、appointment.ts）
│   └── interceptor.ts  # Axios 拦截器配置
├── assets/           # 静态资源
│   ├── images/       # 图片资源
│   └── style/        # 全局样式（global.less、breakpoint.less）
├── components/       # 公共组件（首字母大写，如 Navbar/、Menu/）
│   └── index.ts      # 全局组件注册
├── config/           # 配置文件（settings.json）
├── directive/        # 自定义指令（如 v-permission）
├── hooks/            # 自定义 hooks（use 开头，如 usePermission、useLoading）
├── layout/           # 布局组件（default-layout.vue、page-layout.vue）
├── locale/           # 国际化配置
│   ├── zh-CN/        # 中文语言包
│   └── en-US/        # 英文语言包
├── mock/             # Mock 数据（开发环境使用）
├── router/           # 路由配置
│   ├── guard/        # 路由守卫
│   ├── routes/       # 路由定义
│   │   └── modules/  # 按模块拆分路由
│   └── constants.ts  # 路由常量
├── store/            # Pinia 状态管理
│   └── modules/      # 按模块拆分 Store（user/、app/、tab-bar/）
├── types/            # TypeScript 类型定义
├── utils/            # 工具函数（auth.ts、config.ts、env.ts）
└── views/            # 页面视图（按模块拆分）
    └── appointment/  # 业务模块示例
        └── patients/ # 子模块
            └── index.vue
```

### 2. 命名规范

| 类型       | 命名规则      | 示例                                     |
| -------- | --------- | -------------------------------------- |
| 组件文件     | 大驼峰       | `PatientForm.vue`、`NavBar.vue`         |
| 页面文件     | 小写下划线     | `index.vue`（模块入口）、`patient_detail.vue` |
| 路由模块     | 小写下划线     | `appointment.ts`、`user.ts`             |
| API 文件   | 小驼峰       | `user.ts`、`appointment.ts`             |
| Store 模块 | 小写下划线     | `user/index.ts`                        |
| Hooks 文件 | 小驼峰+use前缀 | `usePermission.ts`、`useLoading.ts`     |
| 工具函数     | 小驼峰       | `auth.ts`、`config.ts`                  |
| 类型文件     | 小写下划线     | `global.d.ts`、`types.ts`               |
| 常量       | 全大写下划线    | `TOKEN_KEY`、`DEFAULT_PAGE_SIZE`        |

## 三、API 接口规范（重要）

### 1. 接口域名配置

**接口域名已统一配置，前端开发时无需添加** **`/api`** **前缀。**

| 配置位置                     | 配置内容                                          | 说明   |
| ------------------------ | --------------------------------------------- | ---- |
| `.env.development`       | `VITE_API_BASE_URL=http://test.com/api` | 开发环境 |
| `.env.production`        | `VITE_API_BASE_URL=/api`                      | 生产环境 |
| `src/api/interceptor.ts` | `axios.defaults.baseURL`                      | 自动设置 |

### 2. API 路径规范

**正确示例：**

```typescript
// ✅ 正确：不添加 /api 前缀
export function getConsultations(params?: { page?: number }) {
  return axios.get('/consultations', { params });
}

export function createConsultation(data: any) {
  return axios.post('/consultations', data);
}

export function getConsultation(id: number) {
  return axios.get(`/consultations/${id}`);
}
```

**错误示例（禁止）：**

```typescript
// ❌ 错误：添加了 /api 前缀，会导致请求路径变成 /api/api/consultations
export function getConsultations(params?: { page?: number }) {
  return axios.get('/api/consultations', { params });
}

// ❌ 错误：添加了 /api 前缀
export function createConsultation(data: any) {
  return axios.post('/api/consultations', data);
}
```

### 3. 路径对照表

| 后端路由                          | 前端调用路径                | 实际请求URL                                        |
| ----------------------------- | --------------------- | ---------------------------------------------- |
| `GET /api/patients`           | `/patients`           | `http://test.com/api/patients`           |
| `POST /api/patients`          | `/patients`           | `http://test.com/api/patients`           |
| `GET /api/appointments/stats` | `/appointments/stats` | `http://test.com/api/appointments/stats` |
| `GET /api/consultations`      | `/consultations`      | `http://test.com/api/consultations`      |

### 4. API 文件规范

**文件位置**：`src/api/` 目录下

**命名规范**：小驼峰，如 `appointment.ts`、`user.ts`

**代码结构**：

```typescript
// src/api/appointment.ts

// 1. 类型定义（放在文件顶部）
export interface Patient {
  id: number;
  name: string;
  // ...
}

// 2. API 函数（按功能分组）
// 患者相关API
export function getPatients(params?: { page?: number; keyword?: string }) {
  return axios.get('/patients', { params });
}

export function createPatient(data: Omit<Patient, 'id'>) {
  return axios.post('/patients', data);
}

export function updatePatient(id: number, data: Partial<Patient>) {
  return axios.put(`/patients/${id}`, data);
}

export function deletePatient(id: number) {
  return axios.delete(`/patients/${id}`);
}
```

### 5. API 开发检查清单

**每次新增或修改 API 接口时，确认以下内容：**

```
□ 接口路径是否以 / 开头？（如 /patients）
□ 接口路径是否没有 /api 前缀？（禁止 /api/patients）
□ 是否在正确的 API 文件中定义？（如 patients 相关放在 appointment.ts）
□ 是否定义了 TypeScript 类型？
□ 是否遵循了命名规范？
□ 是否与后端路由路径一致？
```

## 四、组件使用规范

### 1. Arco Design 组件引入

```typescript
// main.ts - 全局注册（推荐方式）
import ArcoVue from '@arco-design/web-vue';
import ArcoVueIcon from '@arco-design/web-vue/es/icon';

app.use(ArcoVue);
app.use(ArcoVueIcon);

// 使用图标组件
<icon-plus />
<icon-search />
<icon-down />
```

### 2. 按需引入组件

```typescript
// 局部引入（适用于低频组件）
import { Message, Modal, Dropdown, Menu } from '@arco-design/web-vue';
import { IconPlus, IconSearch } from '@arco-design/web-vue/es/icon';
```

### 3. 组件属性与事件规范

```vue
<template>
  <!-- 属性使用驼峰命名 -->
  <a-table
    :row-key="rowKey"
    :loading="loading"
    :pagination="pagination"
    :columns="columns"
    :data="tableData"
    :bordered="false"
    @row-dblclick="handleRowDoubleClick"
  />

  <!-- 事件名使用小写 -->
  <a-button type="primary" @click="handleSubmit">
    <template #icon>
      <icon-plus />
    </template>
    新增
  </a-button>
</template>
```

### 4. 常用组件使用示例

#### 表格组件

```vue
<template>
  <a-table
    row-key="id"
    :loading="loading"
    :pagination="pagination"
    :columns="columns"
    :data="tableData"
    :bordered="false"
  >
    <template #gender="{ record }">
      {{ record.gender === 1 ? '男' : '女' }}
    </template>
    <template #actions="{ record }">
      <a-button type="text" size="small" @click="handleEdit(record)">
        编辑
      </a-button>
    </template>
  </a-table>
</template>

<script setup lang="ts">
import type { TableColumnData } from '@arco-design/web-vue/es/table/interface';

const columns = computed<TableColumnData[]>(() => [
  { title: 'ID', dataIndex: 'id', width: 80 },
  { title: '姓名', dataIndex: 'name' },
  { title: '性别', dataIndex: 'gender', slotName: 'gender', width: 80 },
  { title: '操作', dataIndex: 'actions', slotName: 'actions' },
]);
</script>
```

#### 表单组件

```vue
<template>
  <a-form
    ref="formRef"
    :model="form"
    :rules="rules"
    layout="horizontal"
    label-col="60px"
    wrapper-col="200px"
  >
    <a-form-item label="姓名" field="name">
      <a-input v-model="form.name" placeholder="请输入姓名" />
    </a-form-item>
    <a-form-item label="性别" field="gender">
      <a-radio-group v-model="form.gender">
        <a-radio :value="1">男</a-radio>
        <a-radio :value="2">女</a-radio>
      </a-radio-group>
    </a-form-item>
  </a-form>
</template>
```

#### 模态框组件

```vue
<template>
  <a-modal
    v-model:visible="modalVisible"
    :title="modalTitle"
    @ok="handleModalOk"
    @cancel="handleModalCancel"
  >
    <!-- 内容 -->
  </a-modal>
</template>

<script setup lang="ts">
import { Modal } from '@arco-design/web-vue';

// 确认对话框
Modal.confirm({
  title: '确认删除',
  content: '您确认删除当前数据吗？',
  onOk: async () => {
    // 执行删除
  },
});
</script>
```

## 五、路由配置规范

### 1. 路由模块定义

```typescript
// src/router/routes/modules/appointment.ts
import { DEFAULT_LAYOUT } from '../base';
import { AppRouteRecordRaw } from '../types';

const APPOINTMENT: AppRouteRecordRaw = {
  path: '/appointment',
  name: 'appointment',
  component: DEFAULT_LAYOUT,
  meta: {
    id: 'appointment',
    locale: 'menu.appointment',
    icon: 'icon-calendar',
    requiresAuth: true,
    order: 8,
  },
  children: [
    {
      path: 'patients',
      name: 'Patients',
      component: () => import('@/views/appointment/patients/index.vue'),
      meta: {
        locale: 'menu.appointment.patients',
        requiresAuth: true,
        roles: ['*'],
      },
    },
  ],
};

export default APPOINTMENT;
```

### 2. 路由元信息（meta）规范

```typescript
interface RouteMeta {
  id?: string;           // 路由唯一标识
  locale?: string;       // 国际化 key
  icon?: string;         // 菜单图标
  requiresAuth?: boolean; // 是否需要登录
  roles?: string[];      // 允许访问的角色（['*'] 表示所有角色）
  order?: number;        // 菜单排序
  hideInMenu?: boolean;  // 是否在菜单中隐藏
}
```

### 3. 路由懒加载

```typescript
// 推荐：使用动态导入
component: () => import('@/views/appointment/patients/index.vue')

// 批量扫描模块
const modules = import.meta.glob('@/views/appointment/*/index.vue', {
  eager: true,
});
```

## 六、权限控制规范

### 1. 路由权限

```typescript
// src/hooks/permission.ts
export default function usePermission() {
  const userStore = useUserStore();
  return {
    accessRouter(route: RouteLocationNormalized | RouteRecordRaw) {
      return (
        !route.meta?.requiresAuth ||
        !route.meta?.roles ||
        route.meta?.roles?.includes('*') ||
        route.meta?.roles?.includes(userStore.role)
      );
    },
  };
}
```

### 2. 按钮权限（v-permission 指令）

```vue
<template>
  <!-- 只有 admin 角色可见 -->
  <a-button v-permission="['admin']" type="primary">删除</a-button>

  <!-- admin 和 user 角色可见 -->
  <a-button v-permission="['admin', 'user']">编辑</a-button>
</template>
```

### 3. 路由守卫配置

```typescript
// src/router/guard/permission.ts
import type { Router } from 'vue-router';

function setupPermissionGuard(router: Router) {
  router.beforeEach(async (to, from, next) => {
    // 权限校验逻辑
    const permission = usePermission();
    if (permission.accessRouter(to)) {
      next();
    } else {
      next({ name: '403' });
    }
  });
}
```

## 七、接口请求规范

### 1. 拦截器配置

```typescript
// src/api/interceptor.ts
import axios from 'axios';
import { getToken } from '@/utils/auth';

// 请求拦截器
axios.interceptors.request.use(
  (config) => {
    const token = getToken();
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => Promise.reject(error)
);

// 响应拦截器
axios.interceptors.response.use(
  (response) => response,
  (error) => {
    const { status } = error.response || {};
    switch (status) {
      case 401:
        // 跳转登录页
        break;
      case 403:
        // 无权限提示
        break;
      case 500:
        // 服务器错误提示
        break;
    }
    return Promise.reject(error);
  }
);
```

### 2. API 函数定义

```typescript
// src/api/user.ts
import axios from 'axios';

export interface LoginData {
  username: string;
  password: string;
}

export interface LoginRes {
  code: number;
  message: string;
  data: {
    token: string;
    user: UserInfo;
  };
  timestamp: number;
}

export function login(data: LoginData) {
  return axios.post<LoginRes>('/accounts/login', data);
}

export function getUserInfo() {
  return axios.get<{ code: number; message: string; data: UserInfo }>('/accounts/profile');
}
```

### 3. 组件中调用 API

```typescript
import { ref } from 'vue';
import { Message } from '@arco-design/web-vue';
import { getPatients, type Patient } from '@/api/appointment';

const loading = ref(false);
const patientsList = ref<Patient[]>([]);

const fetchPatients = async () => {
  loading.value = true;
  try {
    const response = await getPatients({ page: 1, page_size: 20 });
    if (response.data.code === 200) {
      patientsList.value = response.data.data;
    } else {
      Message.error(response.data.message || '获取数据失败');
    }
  } catch (error) {
    Message.error('获取数据失败');
  } finally {
    loading.value = false;
  }
};
```

## 八、状态管理规范（Pinia）

### 1. Store 定义

```typescript
// src/store/modules/user/index.ts
import { defineStore } from 'pinia';
import { login, logout, getUserInfo } from '@/api/user';
import { setToken, clearToken } from '@/utils/auth';
import { UserState } from './types';

const useUserStore = defineStore('user', {
  state: (): UserState => ({
    id: undefined,
    username: undefined,
    name: undefined,
    role: '',
    avatar: undefined,
  }),

  getters: {
    userInfo(state: UserState): UserState {
      return { ...state };
    },
  },

  actions: {
    setInfo(partial: Partial<UserState>) {
      this.$patch(partial);
    },

    resetInfo() {
      this.$reset();
    },

    async login(loginForm: LoginData) {
      const res = await login(loginForm);
      setToken(res.data.data.token);
      this.setInfo(res.data.data.user);
      return res.data;
    },

    async logout() {
      await logout();
      this.resetInfo();
      clearToken();
    },
  },
});

export default useUserStore;
```

### 2. 组件中使用 Store

```typescript
import { useUserStore } from '@/store';

const userStore = useUserStore();

// 获取状态
const userInfo = computed(() => userStore.userInfo);

// 调用 action
await userStore.login({ username: 'admin', password: '123456' });
```

## 九、国际化规范

### 1. 语言包定义

```typescript
// src/locale/zh-CN.ts
export default {
  'menu.dashboard': '仪表盘',
  'menu.appointment': '预约管理',
  'menu.appointment.patients': '患者管理',
  'menu.appointment.doctors': '医生管理',
};
```

### 2. 组件中使用

```vue
<template>
  <a-menu-item>{{ $t('menu.appointment.patients') }}</a-menu-item>
</template>

<script setup>
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const title = t('menu.appointment.patients');
</script>
```

## 十、样式规范

### 1. 样式隔离

```vue
<template>
  <div class="container">
    <!-- 内容 -->
  </div>
</template>

<style scoped lang="less">
.container {
  padding: 0 20px 20px 20px;
}
</style>
```

### 2. 使用 Arco Design 样式变量

```less
// 使用内置变量
.container {
  background-color: var(--color-bg-1);
  border: 1px solid var(--color-border);
}

.danger-text {
  color: var(--color-danger);
}
```

### 3. 响应式断点

```less
// 使用断点变量
.container {
  padding: 20px;

  @media (max-width: @screen-md) {
    padding: 10px;
  }
}
```

## 十一、表单布局规范（重要）

### 1. 表单布局方式选择

| 布局方式             | 适用场景    | 配置方式                         |
| ---------------- | ------- | ---------------------------- |
| 水平布局（horizontal） | 模态框、详情页 | `layout="horizontal"` + 栅格配置 |
| 行内布局（inline）     | 搜索栏、筛选区 | `layout="inline"`            |
| 垂直布局（vertical）   | 移动端、窄屏  | `layout="vertical"`          |

### 2. 水平布局表单规范（推荐）

**正确示例：使用栅格系统**

```vue
<template>
  <a-form
    ref="formRef"
    :model="form"
    :rules="rules"
    layout="horizontal"
    :label-col-props="{ span: 6 }"
    :wrapper-col-props="{ span: 18 }"
  >
    <a-row :gutter="16">
      <a-col :span="12">
        <a-form-item label="姓名" field="name">
          <a-input v-model="form.name" placeholder="请输入姓名" />
        </a-form-item>
      </a-col>
      <a-col :span="12">
        <a-form-item label="性别" field="gender">
          <a-radio-group v-model="form.gender">
            <a-radio :value="1">男</a-radio>
            <a-radio :value="2">女</a-radio>
          </a-radio-group>
        </a-form-item>
      </a-col>
    </a-row>
    <a-row :gutter="16">
      <a-col :span="12">
        <a-form-item label="年龄" field="age">
          <a-input-number v-model="form.age" placeholder="请输入年龄" />
        </a-form-item>
      </a-col>
      <a-col :span="12">
        <a-form-item label="电话" field="phone">
          <a-input v-model="form.phone" placeholder="请输入电话" />
        </a-form-item>
      </a-col>
    </a-row>
  </a-form>
</template>
```

**错误示例：使用固定宽度（禁止）**

```vue
<!-- ❌ 错误：固定宽度会导致换行问题 -->
<a-form
  layout="horizontal"
  label-col="60px"
  wrapper-col="200px"
>
  <a-form-item label="姓名" field="name">
    <div style="display: flex; align-items: center">
      <a-input v-model="form.name" style="flex: 1" />
      <span style="color: #ff4d4f">*</span>
    </div>
  </a-form-item>
</a-form>
```

### 3. 表单项布局规范

| 规范项   | 正确做法                           | 错误做法                          |
| ----- | ------------------------------ | ----------------------------- |
| 标签宽度  | 使用 `label-col-props` 栅格配置      | 使用 `label-col="60px"` 固定宽度    |
| 内容宽度  | 使用 `wrapper-col-props` 栅格配置    | 使用 `wrapper-col="200px"` 固定宽度 |
| 必填标记  | 使用 `rules` 配置 `required: true` | 手动添加 `*` span 元素              |
| 多列表单  | 使用 `a-row` + `a-col` 栅格布局      | 使用内联 `div` + `flex`           |
| 表单项对齐 | 依赖栅格系统自动对齐                     | 手动计算宽度                        |

### 4. 模态框表单宽度规范

```vue
<template>
  <a-modal
    v-model:visible="visible"
    title="新增患者"
    :width="600"
    @ok="handleOk"
  >
    <a-form
      ref="formRef"
      :model="form"
      :rules="rules"
      layout="horizontal"
      :label-col-props="{ span: 6 }"
      :wrapper-col-props="{ span: 18 }"
    >
      <!-- 表单项 -->
    </a-form>
  </a-modal>
</template>
```

**模态框宽度建议：**

| 表单项数量 | 推荐宽度   | 栅格配置                           |
| ----- | ------ | ------------------------------ |
| 1-3 项 | 400px  | `{ span: 8 }` / `{ span: 16 }` |
| 4-6 项 | 520px  | `{ span: 6 }` / `{ span: 18 }` |
| 7+ 项  | 600px+ | 双列布局 `{ span: 12 }`            |

### 5. 搜索栏表单规范

```vue
<template>
  <a-row>
    <a-col :flex="1">
      <a-form :model="searchForm" layout="inline">
        <a-form-item label="关键词">
          <a-input
            v-model="searchForm.keyword"
            placeholder="请输入关键词"
            style="width: 200px"
          />
        </a-form-item>
        <a-form-item label="状态">
          <a-select
            v-model="searchForm.status"
            placeholder="请选择状态"
            style="width: 150px"
          >
            <a-option :value="1">启用</a-option>
            <a-option :value="0">禁用</a-option>
          </a-select>
        </a-form-item>
      </a-form>
    </a-col>
    <a-col>
      <a-space>
        <a-button type="primary" @click="handleSearch">
          <template #icon><icon-search /></template>
          搜索
        </a-button>
        <a-button @click="handleReset">重置</a-button>
      </a-space>
    </a-col>
  </a-row>
</template>
```

### 6. 表单验证规范

**正确方式：使用 rules 配置**

```typescript
const rules = {
  name: [{ required: true, message: '请输入姓名' }],
  phone: [
    { required: true, message: '请输入电话' },
    { match: /^1[3-9]\d{9}$/, message: '请输入正确的手机号' },
  ],
};
```

**错误方式：手动处理（禁止）**

```vue
<!-- ❌ 错误：手动添加星号和验证 -->
<a-form-item label="姓名" field="name" hide-asterisk>
  <div style="display: flex; align-items: center">
    <a-input v-model="form.name" />
    <span style="color: #ff4d4f">*</span>
  </div>
</a-form-item>
```

## 十二、企业级UI开发规范

### 1. 页面结构规范

**标准页面结构：**

```vue
<template>
  <div class="container">
    <!-- 卡片容器 -->
    <a-card class="general-card" :title="pageTitle">
      <template #extra>
        <!-- 操作按钮区 -->
        <a-button type="primary" @click="handleAdd">
          <template #icon><icon-plus /></template>
          新增
        </a-button>
      </template>

      <!-- 搜索栏 -->
      <a-row>
        <a-col :flex="1">
          <a-form :model="searchForm" layout="inline">
            <!-- 搜索项 -->
          </a-form>
        </a-col>
      </a-row>

      <!-- 分隔线 -->
      <a-divider style="margin-top: 0" />

      <!-- 数据表格 -->
      <a-table
        row-key="id"
        :loading="loading"
        :pagination="pagination"
        :columns="columns"
        :data="tableData"
        :bordered="false"
      >
        <!-- 插槽 -->
      </a-table>
    </a-card>

    <!-- 模态框 -->
    <a-modal v-model:visible="modalVisible" :title="modalTitle">
      <!-- 表单 -->
    </a-modal>
  </div>
</template>

<style scoped lang="less">
.container {
  padding: 0 20px 20px 20px;
}
</style>
```

### 2. 卡片样式规范

```vue
<template>
  <!-- 使用 a-card 作为主容器 -->
  <a-card class="general-card" title="页面标题">
    <!-- 内容 -->
  </a-card>
</template>

<style scoped lang="less">
// 使用全局卡片样式，无需额外定义
// .general-card 已在全局样式中定义
</style>
```

### 3. 表格样式规范

```vue
<template>
  <a-table
    row-key="id"
    :loading="loading"
    :pagination="pagination"
    :columns="columns"
    :data="tableData"
    :bordered="false"
  >
    <!-- 状态列使用标签 -->
    <template #status="{ record }">
      <a-tag :color="record.status === 1 ? 'green' : 'red'">
        {{ record.status === 1 ? '启用' : '禁用' }}
      </a-tag>
    </template>

    <!-- 操作列使用下拉菜单 -->
    <template #actions="{ record }">
      <a-dropdown>
        <a-button type="text" size="small">
          管理 <icon-down />
        </a-button>
        <template #content>
          <a-menu>
            <a-menu-item @click="handleView(record)">查看</a-menu-item>
            <a-menu-item @click="handleEdit(record)">编辑</a-menu-item>
            <a-menu-item style="color: var(--color-danger)" @click="handleDelete(record.id)">
              删除
            </a-menu-item>
          </a-menu>
        </template>
      </a-dropdown>
    </template>
  </a-table>
</template>
```

### 4. 详情展示规范

```vue
<template>
  <a-modal v-model:visible="viewVisible" title="详情" width="600px">
    <a-descriptions :column="1" bordered>
      <a-descriptions-item label="姓名">{{ viewData.name }}</a-descriptions-item>
      <a-descriptions-item label="性别">
        {{ viewData.gender === 1 ? '男' : '女' }}
      </a-descriptions-item>
      <a-descriptions-item label="创建时间">{{ viewData.create_time }}</a-descriptions-item>
    </a-descriptions>
    <template #footer>
      <a-button @click="viewVisible = false">关闭</a-button>
    </template>
  </a-modal>
</template>
```

### 5. 常见问题与解决方案

| 问题       | 原因                        | 解决方案                                   |
| -------- | ------------------------- | -------------------------------------- |
| 表单标签换行   | 使用固定宽度 `label-col="60px"` | 改用栅格配置 `label-col-props="{ span: 6 }"` |
| 表单项不对齐   | 手动计算宽度                    | 使用 `a-row` + `a-col` 栅格布局              |
| 必填星号位置错误 | 手动添加 span                 | 使用 `rules` 配置 `required: true`         |
| 模态框表单太窄  | 未设置模态框宽度                  | 设置 `width="600"`                       |
| 表单项挤在一起  | 未设置间距                     | 使用 `:gutter="16"` 设置列间距                |

### 6. UI开发检查清单

**每次开发表单时，确认以下内容：**

```
□ 是否使用栅格布局而非固定宽度？
□ 是否使用 rules 配置必填验证？
□ 是否避免了手动添加 * 星号？
□ 模态框是否设置了合适的宽度？
□ 表单项是否使用 a-row + a-col 布局？
□ 是否使用了 Arco Design 的内置样式变量？
□ 是否避免了内联样式（style="..."）？
□ 表格是否设置了 :bordered="false"？
□ 操作列是否使用下拉菜单？
□ 详情是否使用 a-descriptions 组件？
```

### 7. 参考官方示例

开发前建议参考 Arco Design Pro 官方示例：

| 页面类型 | 参考文件                                                      |
| ---- | --------------------------------------------------------- |
| 表单页面 | `src/views/user/setting/components/basic-information.vue` |
| 列表页面 | `src/views/list/search-table/index.vue`                   |
| 详情页面 | `src/views/profile/basic/index.vue`                       |
| 登录表单 | `src/views/login/components/login-form.vue`               |

## 十三、性能优化规范

### 1. 路由懒加载

```typescript
component: () => import('@/views/appointment/patients/index.vue')
```

### 2. 组件懒加载

```typescript
import { defineAsyncComponent } from 'vue';

const HeavyComponent = defineAsyncComponent(() =>
  import('@/components/HeavyComponent.vue')
);
```

### 3. 大数据列表优化

```vue
<template>
  <!-- 使用虚拟列表 -->
  <a-virtual-list
    :data="largeDataList"
    :item-size="50"
    :threshold="100"
  >
    <template #item="{ item }">
      <div class="list-item">{{ item.name }}</div>
    </template>
  </a-virtual-list>
</template>
```

### 4. 计算属性缓存

```typescript
// 使用 computed 缓存计算结果
const filteredList = computed(() =>
  list.value.filter(item => item.status === 1)
);
```

## 十四、错误处理规范

### 1. 统一错误提示

```typescript
import { Message, Notification } from '@arco-design/web-vue';

// 简单提示
Message.success('操作成功');
Message.error('操作失败');
Message.warning('请注意');

// 复杂通知
Notification.success({
  title: '成功',
  content: '数据保存成功',
  duration: 3000,
});
```

### 2. 模态框表单提交规范（重要）

**核心原则：表单提交必须等待接口返回成功后才可关闭模态框，出现异常根据接口返回的消息进行提示。**

#### 2.1 正确实现方式

```vue
<template>
  <a-modal
    v-model:visible="modalVisible"
    :title="modalTitle"
    @before-ok="handleBeforeOk"
    @cancel="handleModalCancel"
  >
    <a-form ref="formRef" :model="form" :rules="rules">
      <!-- 表单项 -->
    </a-form>
  </a-modal>
</template>

<script setup lang="ts">
const handleBeforeOk = async () => {
  // 1. 表单验证
  if (!formRef.value) {
    return false;
  }
  
  try {
    await formRef.value.validate();
  } catch (error) {
    return false; // 验证失败，阻止关闭
  }

  // 2. 提交数据
  try {
    const response = editingId.value 
      ? await updateRecord(editingId.value, submitData)
      : await createRecord(submitData);

    const { code, message, data } = response.data;

    // 3. 根据返回码处理
    if (code === 200) {
      Message.success(message || '操作成功');
      fetchList(); // 刷新列表
      return true; // 允许关闭
    }

    // 4. 业务错误处理
    handleApiError({ code, message, data }, fieldMap);
    return false; // 阻止关闭
  } catch (error: any) {
    // 5. 异常处理
    if (error.response) {
      const { data } = error.response;
      handleApiError(
        {
          code: data.code || 500,
          message: data.message || '服务器错误',
          data: data.data,
        },
        fieldMap
      );
    } else if (error.request) {
      handleApiError(
        { code: 500, message: '网络错误，请检查网络连接' },
        fieldMap
      );
    } else {
      handleApiError(
        { code: 500, message: error.message || '请求错误' },
        fieldMap
      );
    }
    return false; // 阻止关闭
  }
};
</script>
```

#### 2.2 错误处理规范

| 返回码 | 处理方式                | 说明     |
| --- | ------------------- | ------ |
| 200 | `return true` 关闭模态框 | 操作成功   |
| 400 | 显示业务错误信息            | 参数错误   |
| 401 | 跳转登录页               | 未登录    |
| 403 | 显示无权限提示             | 无权限    |
| 422 | 显示字段验证错误            | 参数验证失败 |
| 500 | 显示服务器错误提示           | 服务器异常  |

#### 2.3 API 错误处理工具函数

```typescript
// src/utils/errorHandler.ts
import { Message } from '@arco-design/web-vue';

interface ApiError {
  code: number;
  message: string;
  data?: Record<string, string[]>;
}

export function handleApiError(
  error: ApiError,
  fieldMap?: Record<string, string>
) {
  const { code, message, data } = error;

  switch (code) {
    case 400:
      Message.error(message || '参数错误');
      break;
    case 401:
      Message.error('未登录，请先登录');
      // 跳转登录页逻辑
      break;
    case 403:
      Message.error('无接口访问权限');
      break;
    case 404:
      Message.error('数据不存在');
      break;
    case 422:
      // 参数验证失败，显示具体字段错误
      if (data && fieldMap) {
        const errorMessages = Object.entries(data)
          .map(([field, messages]) => {
            const fieldName = fieldMap[field] || field;
            return `${fieldName}：${messages.join('、')}`;
          })
          .join('\n');
        Message.error(errorMessages);
      } else {
        Message.error(message || '参数验证失败');
      }
      break;
    case 500:
      Message.error(message || '服务器内部错误');
      break;
    default:
      Message.error(message || '操作失败');
  }
}
```

#### 2.4 字段名映射

```typescript
// 用于将接口返回的字段名转换为中文显示
const fieldMap: Record<string, string> = {
  name: '姓名',
  gender: '性别',
  age: '年龄',
  phone: '电话',
  region: '地区',
  birthday: '生日',
};
```

#### 2.5 禁止的做法

```typescript
// ❌ 错误：提交后直接关闭，不等待结果
const handleOk = async () => {
  await submitForm(form);
  modalVisible.value = false; // 错误：不等待结果就关闭
};

// ❌ 错误：只处理成功，不处理异常
const handleOk = async () => {
  const res = await submitForm(form);
  if (res.data.code === 200) {
    Message.success('成功');
    return true;
  }
  // 错误：没有处理异常情况
};

// ❌ 错误：异常时关闭模态框
const handleOk = async () => {
  try {
    const res = await submitForm(form);
    modalVisible.value = false;
  } catch (error) {
    modalVisible.value = false; // 错误：异常时不应关闭
  }
};
```

### 3. 删除确认规范

```typescript
import { Modal } from '@arco-design/web-vue';

const handleDelete = (id: number) => {
  Modal.confirm({
    title: '确认删除',
    content: '您确认删除当前数据吗？此操作不可恢复。',
    okText: '确认删除',
    cancelText: '取消',
    onOk: async () => {
      try {
        const response = await deleteRecord(id);
        if (response.data.code === 200) {
          Message.success('删除成功');
          fetchList();
        } else {
          Message.error(response.data.message || '删除失败');
        }
      } catch (error) {
        Message.error('删除失败');
      }
    },
  });
};
```

### 4. 表单验证错误处理规范

**重要**：参数验证失败时，错误详情在 `data` 字段中，格式如下：

```json
{
  "code": 422,
  "message": "参数验证失败",
  "data": {
    "name": ["姓名 字段是必填项。"],
    "phone": ["电话 格式不正确。"]
  }
}
```

**处理方式**：

```typescript
if (code === 422 && data) {
  // 方式一：显示所有错误
  const errors = Object.values(data).flat().join('、');
  Message.error(errors);

  // 方式二：显示第一个错误
  const firstError = Object.values(data)[0]?.[0];
  Message.error(firstError);

  // 方式三：映射字段名后显示
  const errorMessages = Object.entries(data)
    .map(([field, messages]) => {
      const fieldName = fieldMap[field] || field;
      return `${fieldName}${messages.join('、')}`;
    })
    .join('\n');
  Message.error(errorMessages);
}
```

## 十五、ESLint 常见错误规范

### 1. 未使用变量/导入（no-unused-vars）

**错误示例**：

```
warning  'onUnmounted' is defined but never used
warning  'QRCode' is defined but never used
warning  'showWechatBindModal' is assigned a value but never used
```

**原因**：导入了模块或定义了变量，但代码中没有使用

**避免方法**：

```typescript
// ❌ 错误：导入了但没使用
import { ref, onMounted, onUnmounted } from 'vue';  // onUnmounted 未使用

// ✅ 正确：只导入需要的
import { ref, onMounted } from 'vue';

// ❌ 错误：定义了但没使用
const showWechatBindModal = ref(false);  // 未使用

// ✅ 正确：删除未使用的变量
// 如果是预留的功能，可以添加下划线前缀
const _showWechatBindModal = ref(false);  // 下划线前缀表示暂时未使用
```

### 2. 应使用 const（prefer-const）

**错误示例**：

```
error  'wechatBindQrTimer' is never reassigned. Use 'const' instead
```

**原因**：变量定义后没有被重新赋值，应该使用 const

**避免方法**：

```typescript
// ❌ 错误：变量不会被重新赋值，应使用 const
let wechatBindQrTimer = null;

// ✅ 正确：使用 const
const wechatBindQrTimer = ref<number | null>(null);

// ✅ 正确：如果需要重新赋值，才使用 let
let count = 0;
count = 1;  // 有重新赋值，使用 let 是正确的
```

### 3. 常见错误速查表

| 错误类型                               | 错误信息                                   | 原因               | 解决方案              |
| ---------------------------------- | -------------------------------------- | ---------------- | ----------------- |
| no-unused-vars                     | 'xxx' is defined but never used        | 导入/定义了但未使用       | 删除未使用的导入/变量       |
| prefer-const                       | 'xxx' is never reassigned. Use 'const' | 变量未被重新赋值         | 改用 const          |
| no-console                         | Unexpected console statement           | 代码中有 console.log | 删除或使用日志工具         |
| @typescript-eslint/no-explicit-any | Unexpected any                         | 使用了 any 类型       | 定义具体类型            |
| vue/no-mutating-props              | Unexpected mutation of prop            | 直接修改 props       | 使用 emit 或 v-model |

### 4. 自动修复

大部分 ESLint 错误可以自动修复：

```bash
# 自动修复可修复的错误
npm run lint:fix
```

### 5. 开发时避免错误的习惯

| 习惯          | 说明                         |
| ----------- | -------------------------- |
| 写完代码后检查导入   | 删除未使用的 import              |
| 使用 const 优先 | 除非需要重新赋值，否则用 const         |
| 定期运行 lint   | 开发过程中定期运行 npm run lint:fix |
| 预留代码加下划线    | 暂时未使用的变量加 \_ 前缀            |

### 6. VS Code 配置

确保 VS Code 安装了 ESLint 插件，并在保存时自动修复：

```json
// .vscode/settings.json
{
  "editor.codeActionsOnSave": {
    "source.fixAll.eslint": true
  }
}
```

### 7. 提交前检查清单

```
□ 是否运行了 npm run lint:fix？
□ 是否删除了未使用的导入？
□ 是否删除了未使用的变量？
□ 是否将不需要重新赋值的变量改为 const？
□ 是否删除了 console.log？
□ 是否修复了所有 TypeScript 类型错误？
```

## 十六、代码提交规范

### 1. 提交前检查

```bash
# 运行 lint 检查
npm run lint:fix

# 类型检查
npm run type:check
```

### 2. 提交信息规范

```
feat: 新增患者管理模块
fix: 修复登录状态丢失问题
docs: 更新 API 文档
style: 格式化代码
refactor: 重构权限控制逻辑
test: 添加单元测试
chore: 更新依赖版本
```

## 十七、开发流程规范

### 1. 新增业务模块流程

1. 在 `src/views/` 下创建模块目录
2. 在 `src/router/routes/modules/` 添加路由配置
3. 在 `src/api/` 添加接口函数
4. 在 `src/locale/` 添加国际化配置
5. 如需状态管理，在 `src/store/modules/` 添加 Store

### 2. 开发命令

```bash
# 启动开发服务器
npm run dev

# 构建生产版本
npm run build

# 预览构建结果
npm run preview

# 类型检查
npm run type:check

# 代码格式化
npm run lint:fix
```

## 总结

本规范基于 Arco Design Pro 脚手架，涵盖技术栈、目录结构、组件使用、路由配置、权限控制、接口请求、状态管理、国际化、样式规范、性能优化、错误处理等核心内容。开发过程中请严格遵循，确保代码质量和项目可维护性。
