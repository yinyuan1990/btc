import 'axios';

declare module 'axios' {
  export interface AxiosRequestConfig<D = any> {
    skipAuth?: boolean;
    skipGlobalErrorHandler?: boolean;
  }
}
