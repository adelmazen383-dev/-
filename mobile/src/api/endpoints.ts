import { apiClient } from './client';
import type {
  AuthUser,
  CoreClient,
  CoreContract,
  CoreInvoice,
  GuardType,
  LoginResponse,
  PaginationMeta,
  PaymentMethodQuote,
  ProviderAccount,
  ProviderAppointment,
  ProviderContract,
  ProviderInvoice,
  SubscriptionOrder,
  SubscriptionPlan,
  SubscriptionRecord,
  VerifiedContractResult,
  WalletTransaction,
  WhatsAppAlertsSummary,
  WhatsAppBridgeStatus,
  WhatsAppLogEntry,
  WhatsAppSettingsData,
} from '../types/api';

/* ── Authentication & Device Tokens ── */

export const authApi = {
  login: async (payload: {
    email: string;
    password: string;
    device_name?: string;
    platform?: 'ios' | 'android' | 'web';
  }): Promise<LoginResponse> => {
    const { data } = await apiClient.post<LoginResponse>('/auth/login', payload);
    return data;
  },

  registerProvider: async (formData: FormData): Promise<LoginResponse> => {
    const { data } = await apiClient.post<LoginResponse>('/auth/register', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
      timeout: 60000,
    });
    return data;
  },

  forgotPassword: async (email: string, guard: 'provider' | 'web' | 'auto' = 'auto') => {
    const { data } = await apiClient.post<{ message: string }>('/auth/forgot-password', {
      email,
      guard,
    });
    return data;
  },

  resetPassword: async (payload: {
    token: string;
    guard: GuardType;
    password: string;
    password_confirmation: string;
  }) => {
    const { data } = await apiClient.post<{ message: string }>('/auth/reset-password', payload);
    return data;
  },

  me: async () => {
    const { data } = await apiClient.get<{
      guard: GuardType;
      user: AuthUser;
      upcoming_48h_count?: number;
    }>('/auth/me');
    return data;
  },

  updatePassword: async (payload: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }) => {
    const { data } = await apiClient.put<{ message: string }>('/auth/password', payload);
    return data;
  },

  logout: async (pushToken?: string | null) => {
    const { data } = await apiClient.post<{ message: string }>('/auth/logout', {
      push_token: pushToken || undefined,
    });
    return data;
  },

  logoutAll: async () => {
    const { data } = await apiClient.post<{ message: string }>('/auth/logout-all');
    return data;
  },

  deleteAccount: async (currentPassword: string) => {
    const { data } = await apiClient.delete<{
      deleted: boolean;
      mode: 'purged' | 'anonymized';
      message: string;
    }>('/auth/account', {
      data: { current_password: currentPassword },
    });
    return data;
  },

  registerPushToken: async (payload: {
    token: string;
    platform: 'ios' | 'android';
    device_name?: string;
  }) => {
    const { data } = await apiClient.post<{ message: string }>('/devices/push-token', payload);
    return data;
  },
};

/* ── Public Endpoints ── */

export const publicApi = {
  config: async () => {
    const { data } = await apiClient.get<{
      app_name: string;
      website_url: string;
      support_email: string;
      support_phone: string;
      currency: string;
      service_types: Array<{ value: string; label: string; subtitle: string }>;
      payment_fees: Record<string, number>;
    }>('/public/config');
    return data;
  },

  verifyContract: async (contractNumber: string): Promise<VerifiedContractResult> => {
    try {
      const { data } = await apiClient.get<VerifiedContractResult>('/public/verify', {
        params: { contract_number: contractNumber.trim() },
      });
      return data;
    } catch (err: unknown) {
      const e = err as { response?: { status?: number; data?: VerifiedContractResult } };
      if (e.response?.status === 404 && e.response.data) {
        return e.response.data;
      }
      throw err;
    }
  },

  showProviderInvoice: async (token: string) => {
    const { data } = await apiClient.get<{
      invoice: ProviderInvoice;
      methods: Record<'apple_pay' | 'standard' | 'tabby' | 'tamara', PaymentMethodQuote>;
    }>(`/public/provider-invoices/${token}`);
    return data;
  },

  payProviderInvoice: async (token: string, method: 'apple_pay' | 'standard' | 'tabby' | 'tamara') => {
    const { data } = await apiClient.post<{
      success: boolean;
      checkout_url: string;
      method: string;
      base_amount: number;
      fee_amount: number;
      total_payable: number;
    }>(`/public/provider-invoices/${token}/pay`, { method });
    return data;
  },

  showBookingCard: async (token: string) => {
    const { data } = await apiClient.get<{
      invoice: CoreInvoice;
      methods: Record<'apple_pay' | 'standard' | 'tabby' | 'tamara', PaymentMethodQuote>;
    }>(`/public/booking-cards/${token}`);
    return data;
  },

  payBookingCard: async (token: string, method: 'apple_pay' | 'standard' | 'tabby' | 'tamara') => {
    const { data } = await apiClient.post<{
      success: boolean;
      checkout_url: string;
      method: string;
      base_amount: number;
      fee_amount: number;
      total_payable: number;
    }>(`/public/booking-cards/${token}/pay`, { method });
    return data;
  },

  showContractForSigning: async (type: 'core' | 'provider', token: string) => {
    const { data } = await apiClient.get<{
      type: 'core' | 'provider';
      role: 'lessee' | 'lessor';
      contract: ProviderContract | CoreContract;
    }>(`/public/sign/${type}/${token}`);
    return data;
  },

  submitSignature: async (type: 'core' | 'provider', token: string, signatureBase64: string) => {
    const { data } = await apiClient.post<{
      message: string;
      is_complete: boolean;
      download_url?: string | null;
    }>(`/public/sign/${type}/${token}`, { signature: signatureBase64 });
    return data;
  },

  rejectSignature: async (type: 'core' | 'provider', token: string) => {
    const { data } = await apiClient.post<{ message: string }>(`/public/sign/${type}/${token}/reject`);
    return data;
  },
};

/* ── Service Provider Portal ── */

export const providerApi = {
  dashboard: async () => {
    const { data } = await apiClient.get<{
      provider: ProviderAccount;
      metrics: {
        wallet_balance: number;
        held_balance?: number;
        held_invoices?: number;
        total_earned: number;
        total_settled: number;
        total_invoices: number;
        paid_invoices: number;
        pending_invoices: number;
      };
      reminders_48h: ProviderAppointment[];
      recent_invoices: ProviderInvoice[];
      recent_transactions: WalletTransaction[];
      pending_approval_order: SubscriptionOrder | null;
      whatsapp_subscribe_url: string | null;
    }>('/provider/dashboard');
    return data;
  },

  invoices: async (params?: { search?: string; status?: string; page?: number }) => {
    const { data } = await apiClient.get<{
      data: ProviderInvoice[];
      meta: PaginationMeta;
    }>('/provider/invoices', { params });
    return data;
  },

  invoiceShow: async (id: number | string) => {
    const { data } = await apiClient.get<{
      invoice: ProviderInvoice;
      wallet_transaction: WalletTransaction | null;
    }>(`/provider/invoices/${id}`);
    return data;
  },

  invoiceCreate: async (payload: FormData | Record<string, unknown>) => {
    const isForm = payload instanceof FormData;
    const { data } = await apiClient.post<{ message: string; invoice: ProviderInvoice }>(
      '/provider/invoices',
      payload,
      isForm ? { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 60000 } : undefined
    );
    return data;
  },

  invoiceCheckStatus: async (id: number | string) => {
    const { data } = await apiClient.post<{
      paid: boolean;
      status: string;
      message: string;
      invoice: ProviderInvoice;
    }>(`/provider/invoices/${id}/check-status`);
    return data;
  },

  invoiceVerifyAttendance: async (id: number | string, verificationCode: string) => {
    const { data } = await apiClient.post<{
      verified: boolean;
      code: string;
      released_to_wallet: boolean;
      message: string;
      invoice: ProviderInvoice;
    }>(`/provider/invoices/${id}/verify-attendance`, {
      verification_code: verificationCode,
    });
    return data;
  },

  wallet: async (page = 1) => {
    const { data } = await apiClient.get<{
      summary: {
        wallet_balance: number;
        held_balance?: number;
        held_invoices_count?: number;
        total_earned: number;
        total_settled: number;
        bank_name: string | null;
        bank_account_name: string | null;
        iban: string | null;
      };
      held_invoices?: ProviderInvoice[];
      transactions: WalletTransaction[];
      meta: PaginationMeta;
    }>('/provider/wallet', { params: { page } });
    return data;
  },

  appointments: async (filter: 'upcoming' | 'completed' | 'cancelled' | 'all' = 'upcoming', page = 1) => {
    const { data } = await apiClient.get<{
      filter: string;
      counts: { upcoming: number; within48h: number; completed: number; cancelled: number };
      reminders_48h: ProviderAppointment[];
      data: ProviderAppointment[];
      meta: PaginationMeta;
    }>('/provider/appointments', { params: { filter, page } });
    return data;
  },

  appointmentCreate: async (payload: {
    title: string;
    appointment_at: string;
    customer_name?: string;
    customer_phone?: string;
    location?: string;
    notes?: string;
  }) => {
    const { data } = await apiClient.post<{ message: string; appointment: ProviderAppointment }>(
      '/provider/appointments',
      payload
    );
    return data;
  },

  appointmentUpdate: async (
    id: number,
    payload: {
      title: string;
      appointment_at: string;
      customer_name?: string;
      customer_phone?: string;
      location?: string;
      notes?: string;
    }
  ) => {
    const { data } = await apiClient.put<{ message: string; appointment: ProviderAppointment }>(
      `/provider/appointments/${id}`,
      payload
    );
    return data;
  },

  appointmentComplete: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; appointment: ProviderAppointment }>(
      `/provider/appointments/${id}/complete`
    );
    return data;
  },

  appointmentCancel: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; appointment: ProviderAppointment }>(
      `/provider/appointments/${id}/cancel`
    );
    return data;
  },

  appointmentDelete: async (id: number) => {
    const { data } = await apiClient.delete<{ message: string }>(`/provider/appointments/${id}`);
    return data;
  },

  contracts: async (params?: { search?: string; status?: string; page?: number }) => {
    const { data } = await apiClient.get<{
      data: ProviderContract[];
      meta: PaginationMeta;
    }>('/provider/contracts', { params });
    return data;
  },

  contractPrefill: async (invoiceId?: number | string) => {
    const { data } = await apiClient.get<{ prefill: Record<string, string | number | null> }>(
      '/provider/contracts/prefill',
      { params: invoiceId ? { invoice_id: invoiceId } : undefined }
    );
    return data;
  },

  contractShow: async (id: number | string) => {
    const { data } = await apiClient.get<{ contract: ProviderContract }>(`/provider/contracts/${id}`);
    return data;
  },

  contractCreate: async (payload: Record<string, unknown>) => {
    const { data } = await apiClient.post<{ message: string; contract: ProviderContract }>(
      '/provider/contracts',
      payload
    );
    return data;
  },

  contractUpdate: async (id: number | string, payload: Record<string, unknown>) => {
    const { data } = await apiClient.put<{ message: string; contract: ProviderContract }>(
      `/provider/contracts/${id}`,
      payload
    );
    return data;
  },

  contractSend: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; contract: ProviderContract }>(
      `/provider/contracts/${id}/send`
    );
    return data;
  },

  contractCancel: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; contract: ProviderContract }>(
      `/provider/contracts/${id}/cancel`
    );
    return data;
  },

  contractRegeneratePdf: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; contract: ProviderContract }>(
      `/provider/contracts/${id}/regenerate-pdf`
    );
    return data;
  },

  subscription: async () => {
    const { data } = await apiClient.get<{
      provider: ProviderAccount;
      plans: SubscriptionPlan[];
      features: string[];
      contact_note: string;
      web_portal_url: string;
      telr_ready: boolean;
      tamara_ready: boolean;
      orders: SubscriptionOrder[];
      subscriptions: SubscriptionRecord[];
    }>('/provider/subscription');
    return data;
  },

  subscriptionCheckout: async (durationMonths: number, method: 'telr' | 'tamara' = 'telr') => {
    const { data } = await apiClient.post<{ checkout_url: string; order: SubscriptionOrder }>(
      '/provider/subscription/checkout',
      { duration_months: durationMonths, method }
    );
    return data;
  },

  subscriptionOrderCheckStatus: async (orderId: number) => {
    const { data } = await apiClient.post<{
      paid: boolean;
      message: string;
      order: SubscriptionOrder;
      provider: ProviderAccount;
    }>(`/provider/subscription/orders/${orderId}/check-status`);
    return data;
  },

  profile: async () => {
    const { data } = await apiClient.get<{
      provider: ProviderAccount;
      subscriptions: SubscriptionRecord[];
      whatsapp_edit_url: string | null;
      read_only_notice: string;
    }>('/provider/profile');
    return data;
  },
};

/* ── Staff & Admin Portal ── */

export const adminApi = {
  dashboard: async () => {
    const { data } = await apiClient.get<{
      is_admin: boolean;
      core: {
        total_contracts: number;
        signed_contracts: number;
        pending_contracts: number;
        rejected_contracts: number;
        cancelled_contracts: number;
        total_rent_signed: number;
        total_site_profit: number;
        total_customers: number;
        total_invoices: number;
        paid_invoices: number;
        pending_invoices: number;
        paid_invoice_volume: number;
      };
      providers_overview: {
        total_providers: number;
        pending_approval: number;
        active_subscribers: number;
        total_wallet_owed: number;
        total_settled: number;
        total_invoices: number;
        paid_invoices: number;
        paid_volume: number;
        total_held_balance?: number;
        held_invoices_count?: number;
        overdue_held_balance?: number;
        overdue_held_count?: number;
        overdue_held_hours?: number;
        failed_delivery_count?: number;
      } | null;
      whatsapp_alerts?: WhatsAppAlertsSummary | null;
      overdue_held_invoices?: ProviderInvoice[];
      recent_contracts: CoreContract[];
      recent_invoices: CoreInvoice[];
    }>('/admin/dashboard');
    return data;
  },

  invoices: async (params?: { search?: string; status?: string; page?: number }) => {
    const { data } = await apiClient.get<{ data: CoreInvoice[]; meta: PaginationMeta }>(
      '/admin/invoices',
      { params }
    );
    return data;
  },

  invoiceCreate: async (payload: Record<string, unknown>) => {
    const { data } = await apiClient.post<{
      message: string;
      gateway_warning: string | null;
      invoice: CoreInvoice;
    }>('/admin/invoices', payload);
    return data;
  },

  invoiceCheckStatus: async (id: number) => {
    const { data } = await apiClient.post<{
      paid: boolean;
      message: string;
      invoice: CoreInvoice;
    }>(`/admin/invoices/${id}/check-status`);
    return data;
  },

  invoiceMarkPaid: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; invoice: CoreInvoice }>(
      `/admin/invoices/${id}/mark-as-paid`
    );
    return data;
  },

  invoiceRetryTelr: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; invoice: CoreInvoice }>(
      `/admin/invoices/${id}/retry-telr`
    );
    return data;
  },

  invoiceRetryTamara: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; invoice: CoreInvoice }>(
      `/admin/invoices/${id}/retry-tamara`
    );
    return data;
  },

  invoiceUpdatePaymentLink: async (id: number, paymentUrl: string) => {
    const { data } = await apiClient.post<{ message: string; invoice: CoreInvoice }>(
      `/admin/invoices/${id}/update-payment-link`,
      { payment_url: paymentUrl }
    );
    return data;
  },

  contracts: async (params?: { search?: string; status?: string; page?: number }) => {
    const { data } = await apiClient.get<{ data: CoreContract[]; meta: PaginationMeta }>(
      '/admin/contracts',
      { params }
    );
    return data;
  },

  contractCreate: async (payload: Record<string, unknown>) => {
    const { data } = await apiClient.post<{ message: string; contract: CoreContract }>(
      '/admin/contracts',
      payload
    );
    return data;
  },

  contractUpdate: async (id: number, payload: Record<string, unknown>) => {
    const { data } = await apiClient.put<{ message: string; contract: CoreContract }>(
      `/admin/contracts/${id}`,
      payload
    );
    return data;
  },

  contractDelete: async (id: number) => {
    const { data } = await apiClient.delete<{ message: string }>(`/admin/contracts/${id}`);
    return data;
  },

  contractRegeneratePdf: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; contract: CoreContract }>(
      `/admin/contracts/${id}/regenerate-pdf`
    );
    return data;
  },

  contractSend: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; contract: CoreContract }>(
      `/admin/contracts/${id}/send`
    );
    return data;
  },

  contractCancel: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; contract: CoreContract }>(
      `/admin/contracts/${id}/cancel`
    );
    return data;
  },

  clients: async (params?: { search?: string; type?: string; page?: number }) => {
    const { data } = await apiClient.get<{ data: CoreClient[]; meta: PaginationMeta }>(
      '/admin/clients',
      { params }
    );
    return data;
  },

  clientCreate: async (payload: Record<string, unknown>) => {
    const { data } = await apiClient.post<{ message: string; client: CoreClient }>(
      '/admin/clients',
      payload
    );
    return data;
  },

  clientUpdate: async (id: number, payload: Record<string, unknown>) => {
    const { data } = await apiClient.put<{ message: string; client: CoreClient }>(
      `/admin/clients/${id}`,
      payload
    );
    return data;
  },

  clientDelete: async (id: number) => {
    const { data } = await apiClient.delete<{ message: string }>(`/admin/clients/${id}`);
    return data;
  },

  providers: async (params?: { search?: string; approval_status?: string; page?: number }) => {
    const { data } = await apiClient.get<{ data: ProviderAccount[]; meta: PaginationMeta }>(
      '/admin/providers',
      { params }
    );
    return data;
  },

  providerShow: async (id: number | string) => {
    const { data } = await apiClient.get<{
      provider: ProviderAccount;
      subscriptions: SubscriptionRecord[];
      subscription_orders: SubscriptionOrder[];
      wallet_transactions: WalletTransaction[];
      recent_invoices: ProviderInvoice[];
    }>(`/admin/providers/${id}`);
    return data;
  },

  providerUpdate: async (id: number, payload: Record<string, unknown>) => {
    const { data } = await apiClient.put<{ message: string; provider: ProviderAccount }>(
      `/admin/providers/${id}`,
      payload
    );
    return data;
  },

  providerApprove: async (id: number) => {
    const { data } = await apiClient.post<{
      message: string;
      free_trial_granted?: boolean;
      provider: ProviderAccount;
    }>(`/admin/providers/${id}/approve-account`);
    return data;
  },

  providerReject: async (id: number, reason: string) => {
    const { data } = await apiClient.post<{ message: string; provider: ProviderAccount }>(
      `/admin/providers/${id}/reject-account`,
      { rejection_reason: reason }
    );
    return data;
  },

  providerToggleActive: async (id: number) => {
    const { data } = await apiClient.post<{ message: string; provider: ProviderAccount }>(
      `/admin/providers/${id}/toggle-active`
    );
    return data;
  },

  providerActivateSub: async (id: number, durationMonths: number, amount = 0, paymentReference?: string, notes?: string) => {
    const { data } = await apiClient.post<{ message: string; provider: ProviderAccount }>(
      `/admin/providers/${id}/subscription/activate`,
      { duration_months: durationMonths, amount, payment_reference: paymentReference, notes }
    );
    return data;
  },

  providerSuspendSub: async (id: number, notes?: string) => {
    const { data } = await apiClient.post<{ message: string; provider: ProviderAccount }>(
      `/admin/providers/${id}/subscription/suspend`,
      { notes }
    );
    return data;
  },

  providerSettleWallet: async (
    id: number,
    settleMode: 'full' | 'partial' = 'full',
    amount?: number,
    reference?: string,
    notes?: string
  ) => {
    const { data } = await apiClient.post<{
      message: string;
      provider: ProviderAccount;
      transaction: WalletTransaction;
    }>(`/admin/providers/${id}/wallet/settle`, {
      settle_mode: settleMode,
      amount,
      reference,
      notes,
    });
    return data;
  },

  subscriptionOrderVerify: async (orderId: number) => {
    const { data } = await apiClient.post<{ paid: boolean; message: string; order: SubscriptionOrder }>(
      `/admin/subscription-orders/${orderId}/verify`
    );
    return data;
  },

  subscriptionOrderApprove: async (orderId: number, notes?: string) => {
    const { data } = await apiClient.post<{ message: string; subscription: SubscriptionRecord }>(
      `/admin/subscription-orders/${orderId}/approve`,
      { admin_notes: notes }
    );
    return data;
  },

  subscriptionOrderReject: async (orderId: number, notes?: string) => {
    const { data } = await apiClient.post<{ message: string }>(
      `/admin/subscription-orders/${orderId}/reject`,
      { admin_notes: notes }
    );
    return data;
  },

  providerInvoices: async (params?: {
    search?: string;
    status?: string;
    attendance_status?: string;
    page?: number;
  }) => {
    const { data } = await apiClient.get<{ data: ProviderInvoice[]; meta: PaginationMeta }>(
      '/admin/provider-invoices',
      { params }
    );
    return data;
  },

  providerInvoiceCheckStatus: async (id: number) => {
    const { data } = await apiClient.post<{ paid: boolean; message: string; invoice: ProviderInvoice }>(
      `/admin/provider-invoices/${id}/check-status`
    );
    return data;
  },

  providerInvoiceConfirmPaid: async (id: number, paymentMethod = 'standard') => {
    const { data } = await apiClient.post<{ message: string; invoice: ProviderInvoice }>(
      `/admin/provider-invoices/${id}/confirm-paid`,
      { payment_method: paymentMethod }
    );
    return data;
  },

  providerInvoiceResendAttendanceCode: async (id: number, customerPhone?: string) => {
    const { data } = await apiClient.post<{
      sent: boolean;
      status: string;
      message: string;
      invoice: ProviderInvoice;
    }>(`/admin/provider-invoices/${id}/resend-attendance-code`, {
      customer_phone: customerPhone || undefined,
    });
    return data;
  },

  providerInvoiceConfirmAttendance: async (id: number) => {
    const { data } = await apiClient.post<{
      verified: boolean;
      released_to_wallet: boolean;
      message: string;
      invoice: ProviderInvoice;
    }>(`/admin/provider-invoices/${id}/confirm-attendance`);
    return data;
  },

  wallets: async () => {
    const { data } = await apiClient.get<{
      totals: {
        total_owed: number;
        total_settled: number;
        total_earned: number;
        total_held?: number;
        held_count?: number;
        overdue_held_total?: number;
        overdue_held_count?: number;
        overdue_held_hours?: number;
      };
      held_invoices?: ProviderInvoice[];
      providers_with_balance: ProviderAccount[];
      recent_transactions: WalletTransaction[];
    }>('/admin/wallets');
    return data;
  },

  users: async () => {
    const { data } = await apiClient.get<{
      data: Array<{
        id: number;
        name: string;
        email: string;
        is_active: boolean;
        invoice_template: string;
        roles: string[];
        is_admin: boolean;
        created_at: string | null;
      }>;
      meta: PaginationMeta;
    }>('/admin/users');
    return data;
  },

  userCreate: async (payload: {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    role: 'admin' | 'employee';
    invoice_template: 'taotheeq' | 'sindi';
  }) => {
    const { data } = await apiClient.post<{ message: string }>('/admin/users', payload);
    return data;
  },

  userToggleActive: async (id: number) => {
    const { data } = await apiClient.post<{ message: string }>(`/admin/users/${id}/toggle-active`);
    return data;
  },

  userToggleTemplate: async (id: number) => {
    const { data } = await apiClient.post<{ message: string }>(`/admin/users/${id}/toggle-template`);
    return data;
  },

  userDelete: async (id: number) => {
    const { data } = await apiClient.delete<{ message: string }>(`/admin/users/${id}`);
    return data;
  },

  subscriptionSettingsGet: async () => {
    const { data } = await apiClient.get<{
      config: {
        plans: Record<string, { months: number; enabled: boolean; price: number; label: string }>;
        features_text: string;
        features_list: string[];
        whatsapp: string;
        phone: string;
        email: string;
        bank_name: string;
        bank_account: string;
        bank_iban: string;
        contact_note: string;
      };
    }>('/admin/settings/subscriptions');
    return data;
  },

  subscriptionSettingsSave: async (payload: Record<string, unknown>) => {
    const { data } = await apiClient.put<{ message: string }>('/admin/settings/subscriptions', payload);
    return data;
  },

  mailSettingsGet: async () => {
    const { data } = await apiClient.get<{
      mail: {
        smtp_enabled: boolean;
        smtp_host: string;
        smtp_port: number;
        smtp_encryption: string;
        smtp_username: string;
        has_password?: boolean;
        smtp_from_address: string;
        smtp_from_name: string;
      };
    }>('/admin/settings/mail');
    return data;
  },

  mailSettingsSave: async (payload: Record<string, unknown>) => {
    const { data } = await apiClient.put<{ message: string }>('/admin/settings/mail', payload);
    return data;
  },

  mailSettingsTest: async (testEmail: string) => {
    const { data } = await apiClient.post<{ message: string }>('/admin/settings/mail/test', {
      test_email: testEmail,
    });
    return data;
  },

  whatsappSettingsGet: async () => {
    const { data } = await apiClient.get<{
      whatsapp: WhatsAppSettingsData;
      default_template: string;
      alerts: WhatsAppAlertsSummary;
      logs: WhatsAppLogEntry[];
    }>('/admin/settings/whatsapp');
    return data;
  },

  whatsappSettingsSave: async (payload: {
    message_template: string;
    local_bridge_url: string;
    local_bridge_secret?: string;
    alert_email?: string;
    overdue_held_hours?: number;
  }) => {
    const { data } = await apiClient.put<{
      message: string;
      whatsapp: WhatsAppSettingsData;
    }>('/admin/settings/whatsapp', payload);
    return data;
  },

  whatsappSettingsTest: async (testPhone: string) => {
    const { data } = await apiClient.post<{ sent: boolean; message: string }>(
      '/admin/settings/whatsapp/test',
      { test_phone: testPhone }
    );
    return data;
  },

  whatsappBridgeStatus: async () => {
    const { data } = await apiClient.get<WhatsAppBridgeStatus>('/admin/settings/whatsapp/bridge-status');
    return data;
  },

  whatsappBridgeConnect: async () => {
    const { data } = await apiClient.post<WhatsAppBridgeStatus>('/admin/settings/whatsapp/bridge-connect');
    return data;
  },

  whatsappBridgeLogout: async () => {
    const { data } = await apiClient.post<{ ok: boolean; state?: string; error?: string }>(
      '/admin/settings/whatsapp/bridge-logout'
    );
    return data;
  },

  paymentSettingsGet: async () => {
    const { data } = await apiClient.get<{
      fee_visa_percent: number;
      fee_apple_pay_percent: number;
      fee_tabby_percent: number;
      fee_tamara_percent: number;
    }>('/admin/settings/payment');
    return data;
  },

  paymentSettingsUpdate: async (payload: {
    fee_visa_percent: number;
    fee_apple_pay_percent: number;
    fee_tabby_percent: number;
    fee_tamara_percent: number;
  }) => {
    const { data } = await apiClient.put<{ message: string }>('/admin/settings/payment', payload);
    return data;
  },
};
