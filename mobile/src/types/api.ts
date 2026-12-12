export type GuardType = 'provider' | 'web';

export type ProviderServiceTypeKey =
  | 'coordination'
  | 'photography'
  | 'serviced_suites'
  | 'other';

export interface ProviderDocumentInfo {
  key: string;
  label: string;
  is_image: boolean;
  is_pdf: boolean;
  url: string;
}

export interface ProviderAccount {
  id: number;
  guard: 'provider';
  name: string;
  business_name: string;
  email: string;
  phone: string;
  service_type: ProviderServiceTypeKey;
  service_type_label: string;
  property_kind: string | null;
  custom_service_name: string | null;
  service_description: string | null;
  city: string | null;
  commercial_register: string | null;
  national_id_number: string | null;
  bank_name: string | null;
  bank_account_name: string | null;
  iban: string | null;
  bank_owner_confirmed: boolean;
  is_active: boolean;
  approval_status: 'pending' | 'approved' | 'rejected';
  approval_status_label: string;
  rejection_reason: string | null;
  is_account_approved: boolean;
  is_serviced_suites: boolean;
  subscription_status: 'active' | 'expired' | 'suspended' | 'inactive';
  subscription_status_label: string;
  has_active_subscription: boolean;
  is_first_month_free_trial?: boolean;
  free_trial_eligible?: boolean;
  subscription_starts_at: string | null;
  subscription_ends_at: string | null;
  subscription_days_remaining: number;
  can_operate: boolean;
  wallet_balance: number;
  held_balance?: number;
  total_earned: number;
  total_settled: number;
  documents: ProviderDocumentInfo[];
  invoices_count?: number;
  paid_invoices_count?: number;
  last_login_at: string | null;
  created_at: string | null;
}

export interface StaffAccount {
  id: number;
  guard: 'web';
  name: string;
  email: string;
  is_active: boolean;
  invoice_template: 'taotheeq' | 'sindi' | string;
  roles: string[];
  is_admin: boolean;
  created_at: string | null;
}

export type AuthUser = ProviderAccount | StaffAccount;

export interface LoginResponse {
  message: string;
  token: string;
  token_type: 'Bearer';
  expires_at: string;
  guard: GuardType;
  user: AuthUser;
}

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface ProviderInvoice {
  id: number;
  invoice_number: string;
  public_token: string;
  public_payment_url: string;
  whatsapp_share_url: string;
  service_type: ProviderServiceTypeKey;
  service_type_label: string;
  customer_name: string;
  customer_phone: string;
  customer_email: string | null;
  customer_national_id: string | null;
  title: string;
  description: string | null;
  service_details: Record<string, string>;
  amount: number;
  agreed_amount: number;
  deposit_amount: number;
  paid_previously: number;
  remaining_amount: number;
  gateway_fee_percentage: number;
  gateway_fee_amount: number;
  total_payable: number;
  payment_method: string;
  payment_method_label: string;
  payment_type: 'full' | 'partial' | null;
  payment_type_label: string | null;
  status: 'pending' | 'paid' | 'failed' | 'cancelled';
  status_label: string;
  is_paid: boolean;
  is_wallet_credited: boolean;
  is_amount_held?: boolean;
  held_amount?: number;
  is_held_overdue?: boolean;
  held_duration_hours?: number;
  held_duration_label?: string | null;
  attendance_verification_required?: boolean;
  is_attendance_verified?: boolean;
  attendance_status_label?: string | null;
  attendance_verified_at?: string | null;
  attendance_code_sent?: boolean;
  attendance_delivery_status?: 'sent' | 'failed' | 'pending' | null;
  attendance_delivery_error?: string | null;
  attendance_retry_count?: number;
  is_pending_auto_retry?: boolean;
  paid_at: string | null;
  wallet_credited_at: string | null;
  notes: string | null;
  has_attachment: boolean;
  attachment_is_image: boolean;
  attachment_url: string | null;
  public_attachment_url: string | null;
  has_gateway_session: boolean;
  tamara_status: string | null;
  created_at: string;
  provider?: {
    id: number;
    name: string;
    business_name: string;
    phone: string;
    city: string | null;
    service_type: string;
    service_type_label: string;
  };
}

export interface WalletTransaction {
  id: number;
  type: 'credit' | 'payout' | 'adjustment';
  type_label: string;
  amount: number;
  balance_before: number;
  balance_after: number;
  reference: string | null;
  notes: string | null;
  invoice_id: number | null;
  invoice_number: string | null;
  provider_name?: string | null;
  created_at: string;
}

export interface ProviderAppointment {
  id: number;
  title: string;
  customer_name: string | null;
  customer_phone: string | null;
  location: string | null;
  appointment_at: string;
  formatted_time: string;
  remaining_label: string;
  notes: string | null;
  status: 'upcoming' | 'completed' | 'cancelled';
  status_label: string;
  is_within_48h: boolean;
  is_urgent: boolean;
  is_overdue: boolean;
  created_at: string;
}

export interface ProviderContract {
  id: number;
  contract_number: string;
  provider_invoice_id: number | null;
  lessor_name: string;
  lessor_national_id: string;
  lessor_phone: string;
  lessee_name: string;
  lessee_national_id: string;
  lessee_phone: string;
  property_details: string;
  start_date: string;
  end_date: string;
  rent_amount: number;
  deposit_amount: number;
  tourism_license_number: string | null;
  additional_terms: string | null;
  status:
    | 'draft'
    | 'sent'
    | 'viewed'
    | 'signed_by_lessee'
    | 'signed'
    | 'rejected'
    | 'cancelled';
  status_label: string;
  is_terminal: boolean;
  is_expired: boolean;
  next_signer_role: 'lessee' | 'lessor' | null;
  verification_token: string;
  sign_url: string;
  verify_url: string;
  pdf_url: string | null;
  signed_pdf_url: string | null;
  sent_at: string | null;
  viewed_at: string | null;
  signed_at: string | null;
  rejected_at: string | null;
  logs: Array<{ id: number; event: string; created_at: string }>;
  created_at: string;
}

export interface SubscriptionPlan {
  months: number;
  enabled: boolean;
  price: number;
  label: string;
}

export interface SubscriptionOrder {
  id: number;
  order_number: string;
  duration_months: number;
  plan_name: string;
  amount: number;
  payment_method: string;
  payment_method_label: string;
  status: string;
  status_label: string;
  is_paid: boolean;
  is_pending_payment: boolean;
  paid_at: string | null;
  created_at: string;
}

export interface SubscriptionRecord {
  id: number;
  plan_name: string;
  duration_months: number;
  amount: number;
  starts_at: string;
  ends_at: string;
  status: string;
  payment_reference: string | null;
  notes: string | null;
  created_at: string;
}

export interface CoreInvoice {
  id: number;
  invoice_number: string;
  booking_card_token: string;
  booking_card_url: string;
  public_invoice_url: string;
  template: string;
  customer_name: string;
  phone: string;
  national_id: string;
  apartment_number: string;
  suite_number: string | null;
  property_name: string | null;
  property_location: string | null;
  property_phone: string | null;
  check_in_date: string | null;
  check_out_date: string | null;
  nights_count: number;
  amount: number;
  agreed_amount: number;
  amount_paid: number;
  remaining_amount: number;
  deposit_amount: number;
  base_amount: number;
  fee_percentage: number;
  fee_amount: number;
  total_payable: number;
  payment_method: string;
  payment_method_label: string;
  status: 'pending' | 'paid' | 'partial' | 'failed' | 'cancelled';
  status_label: string;
  is_paid: boolean;
  telr_order_ref: string | null;
  telr_transaction_url: string | null;
  tamara_order_id: string | null;
  tamara_status: string | null;
  tamara_status_label: string | null;
  tamara_url: string | null;
  notes: string | null;
  paid_at: string | null;
  created_at: string;
}

export interface CoreContract {
  id: number;
  contract_number: string;
  customer_id: number;
  lessor_id: number | null;
  customer_name: string | null;
  customer_phone: string | null;
  customer_national_id: string | null;
  lessor_name: string | null;
  lessor_phone: string | null;
  property_details: string;
  start_date: string;
  end_date: string;
  rent_amount: number;
  deposit_amount: number;
  site_profit: number;
  tourism_license_number: string | null;
  additional_terms: string | null;
  status: string;
  status_label: string;
  is_terminal: boolean;
  next_signer_role: 'lessee' | 'lessor' | null;
  verification_token: string;
  sign_url: string;
  verify_url: string;
  pdf_url: string | null;
  signed_pdf_url: string | null;
  signed_at: string | null;
  created_at: string;
}

export interface CoreClient {
  id: number;
  name: string;
  national_id: string;
  phone: string;
  email: string | null;
  address: string | null;
  type: 'lessor' | 'lessee';
  created_at: string;
}

export interface PaymentMethodQuote {
  base: number;
  fee_percentage: number;
  fee_amount: number;
  total: number;
  installment_4: number | null;
}

export interface VerifiedContractResult {
  found: boolean;
  source?: 'core' | 'provider';
  message?: string;
  contract?: {
    contract_number: string;
    status: string;
    status_label: string;
    is_expired: boolean;
    validity_label: string;
    lessee_masked: string;
    created_at: string | null;
    signed_at: string | null;
    start_date: string | null;
    end_date: string | null;
  };
}

export interface WhatsAppBridgeStatus {
  online: boolean;
  state: 'connected' | 'qr_ready' | 'connecting' | 'disconnected' | 'unauthorized' | 'offline' | string;
  qr_data_url?: string | null;
  qr_updated_at?: string | null;
  connected_phone?: string | null;
  connected_name?: string | null;
  last_error?: string | null;
}

export interface WhatsAppAlertsSummary {
  gateway: WhatsAppBridgeStatus | null;
  gateway_disconnected: boolean;
  gateway_error: string | null;
  failed_delivery_count: number;
  pending_retry_count: number;
  overdue_held_count: number;
  overdue_held_amount: number;
  overdue_held_hours: number;
  has_any_alert: boolean;
}

export interface WhatsAppSettingsData {
  driver: string;
  driver_label: string;
  message_template: string;
  local_bridge_url: string;
  has_local_bridge_secret: boolean;
  alert_email: string;
  overdue_held_hours: number;
}

export interface WhatsAppLogEntry {
  id: number;
  invoice_id: number | null;
  invoice_number: string | null;
  provider_name: string | null;
  recipient_phone: string;
  status: 'sent' | 'failed' | 'pending' | string;
  status_label: string;
  triggered_by: string;
  triggered_by_label: string;
  provider_message_id: string | null;
  error_message: string | null;
  created_at: string;
}
